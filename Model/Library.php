<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

class Library
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DocumentQuery $documents,
        private readonly AttachmentInput $input,
        private readonly Publication $publication,
        private readonly PrivateStorage $storage,
        private readonly ChangeLog $changes,
        private readonly Assignment\EffectiveAssignments $assignments,
        private readonly LoggerInterface $logger
    ) {
    }

    public function search(string $query, int $page, int $pageSize, ?int $candidateForProductId = null): array
    {
        $db = $this->resource->getConnection();
        $select = $this->documents->current();
        $term = trim($query);
        if ($candidateForProductId !== null && preg_match('/\A#([1-9]\d{0,9})\z/', $term, $match)) {
            $select->where('a.attachment_id = ?', (int)$match[1]);
        } elseif ($term !== '') {
            $like = '%' . addcslashes($term, '\\%_') . '%';
            $assigned = $this->assignments()->reset(Select::COLUMNS)->columns('p.attachment_id')
                ->where('c.sku LIKE ?', $like);
            $textMatches = $db->quoteInto('a.title LIKE ? OR r.file_name LIKE ?', $like);
            $select->where('(' . $textMatches . ' OR a.attachment_id IN (' . $assigned . '))');
        }
        if ($candidateForProductId !== null) {
            $product = [$candidateForProductId];
            $direct = $this->assignments->explicit($product)->where('p.attachment_id = a.attachment_id');
            $excluded = $this->assignments->exclusions($product)->where('p.attachment_id = a.attachment_id');
            $select->where('NOT EXISTS (' . $direct . ')')->where('NOT EXISTS (' . $excluded . ')');
        }
        $total = (int)$db->fetchOne((clone $select)->reset(Select::COLUMNS)->columns(new \Magento\Framework\DB\Sql\Expression('COUNT(*)')));
        $items = $db->fetchAll($select->order(['a.updated_at DESC', 'a.attachment_id DESC'])
            ->limitPage(max(1, $page), min(100, max(1, $pageSize))));
        return ['items' => $items, 'total' => $total];
    }

    public function get(int $id): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($this->documents->current()->where('a.attachment_id = ?', $id));
        if (!$row) {
            throw new NoSuchEntityException(__('This attachment no longer exists.'));
        }
        $row['skus'] = $db->fetchCol($this->assignments()->where('p.attachment_id = ?', $id)->order('c.sku ASC'));
        $row['store_ids'] = $this->publication->decode($row['store_ids'], 1);
        $row['group_ids'] = $this->publication->decode($row['group_ids'], 0);
        return $row;
    }

    private function assignments(): Select
    {
        return $this->resource->getConnection()->select()
            ->from(['p' => $this->resource->getTableName('kramkit_attachment_product')], [])
            ->joinInner(['c' => $this->resource->getTableName('catalog_product_entity')], 'c.entity_id = p.product_id', ['sku']);
    }

    public function history(int $id): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from(
            $this->resource->getTableName('kramkit_attachment_revision'),
            ['revision_id', 'revision_number', 'file_name', 'file_size', 'sha256', 'created_at', 'download_count',
                'file_store_id', 'review_state', 'scan_state', 'is_current', 'local_title']
        )->where('attachment_id = ?', $id)->order('revision_number DESC'));
    }

    public function save(array $data, ?array $upload, int $actorId): int
    {
        $values = $this->input->normalize($data);
        $id = $values['id'];
        if (!$id && !$upload) {
            throw new LocalizedException(__('Choose a file for the new document.'));
        }
        /** @var \Magento\Framework\DB\Adapter\Pdo\Mysql $db */
        $db = $this->resource->getConnection();
        $products = $values['skus'] ? $this->resolveProducts($values['skus']) : [];
        if (!$products && !$this->assignments->hasRules($id)) {
            throw new LocalizedException(__('Enter at least one SKU or configure an assignment rule first.'));
        }
        $fileStore = $values['file']['file_store_id'];
        if ($fileStore) {
            if (!$upload || ($values['stores'] && !in_array($fileStore, $values['stores'], true))) {
                throw new LocalizedException(__('Upload a translated file and include its store view in the document audience.'));
            }
            $this->checkScope([$fileStore], 'store', 'store_id');
        }
        $this->checkScope($values['stores'], 'store', 'store_id');
        $this->checkScope($values['groups'], 'customer_group', 'customer_group_id');
        $fields = $values['fields'] + [
            'store_ids' => json_encode($values['stores'], JSON_THROW_ON_ERROR),
            'group_ids' => json_encode($values['groups'], JSON_THROW_ON_ERROR),
            'lock_version' => $values['lock'] + 1,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        $table = $this->resource->getTableName('kramkit_attachment');
        $links = $this->resource->getTableName('kramkit_attachment_product');
        $file = $upload !== null ? $this->storage->store($upload) : null;
        $started = false;
        $committing = false;
        try {
            $db->beginTransaction();
            $started = true;
            $current = $id ? $this->lock($id, $values['lock']) : 0;
            $fields['revision_number'] = $current + (int)($file !== null);
            if ($id) {
                $db->update($table, $fields, ['attachment_id = ?' => $id]);
                $db->delete($links, ['attachment_id = ?' => $id]);
            } else {
                $db->insert($table, $fields);
                $id = (int)$db->lastInsertId($table);
            }
            if ($file !== null) {
                $this->addRevision($id, $fields['revision_number'], $file + $values['file']);
            }
            if ($products) {
                $db->insertMultiple($links, array_map(
                    static fn(int $productId): array => ['attachment_id' => $id, 'product_id' => $productId],
                    $products
                ));
            }
            $this->changes->record($id, $file ? 'submit' : 'edit', $fields['lock_version'], $actorId, [
                'revision' => $fields['revision_number'], 'scope' => $fileStore,
                'products' => count($products), 'mode' => $fields['access_mode'], 'active' => $fields['is_active'],
            ]);
            $committing = true;
            $db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($started && $db->getTransactionLevel() > 0) {
                $db->rollBack();
            }
            // A connection lost during COMMIT has an unknown outcome. Never delete a potentially published file.
            if ($file !== null && !$committing) {
                try {
                    $this->storage->discard($file['storage_key']);
                } catch (\Throwable $cleanup) {
                    $this->logger->error('Could not remove an uncommitted attachment.', ['exception' => $cleanup]);
                }
            }
            throw $e;
        }
    }

    public function restore(int $id, int $revisionId, int $lockVersion, int $actorId): void
    {
        $db = $this->resource->getConnection();
        $file = $db->fetchRow($db->select()->from($this->resource->getTableName('kramkit_attachment_revision'), [
            'revision_number', 'storage_key', 'file_name', 'file_size', 'mime_type', 'sha256',
            'file_store_id', 'local_title', 'local_description'
        ])->where('attachment_id = ?', $id)->where('revision_id = ?', $revisionId)
            ->where('review_state = ?', 'approved'));
        if (!$file) {
            throw new NoSuchEntityException(__('The requested revision is unavailable.'));
        }
        $this->storage->read($file);
        $db->beginTransaction();
        try {
            $current = $this->lock($id, $lockVersion);
            if ((int)$file['revision_number'] >= $current) {
                throw new LocalizedException(__('Choose a previous file revision to restore.'));
            }
            unset($file['revision_number']);
            $this->addRevision($id, $current + 1, $file);
            $db->update($this->resource->getTableName('kramkit_attachment'), [
                'revision_number' => $current + 1,
                'lock_version' => $lockVersion + 1,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ], ['attachment_id = ?' => $id]);
            $this->changes->record($id, 'restore', $lockVersion + 1, $actorId, [
                'source_revision_id' => $revisionId, 'revision' => $current + 1,
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function lock(int $id, int $expected): int
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()
            ->from($this->resource->getTableName('kramkit_attachment'), ['lock_version', 'revision_number'])
            ->where('attachment_id = ?', $id)->forUpdate(true));
        if (!$row) {
            throw new NoSuchEntityException(__('This attachment no longer exists.'));
        }
        if ($expected !== (int)$row['lock_version']) {
            throw new LocalizedException(__('Someone changed this document. Reload it and review the latest values.'));
        }
        return (int)$row['revision_number'];
    }

    private function addRevision(int $id, int $number, array $file): void
    {
        $db = $this->resource->getConnection();
        $revisions = $this->resource->getTableName('kramkit_attachment_revision');
        if ($db->fetchOne($db->select()->from($revisions, ['revision_id'])->where('sha256 = ?', $file['sha256'])
            ->where('review_state = ?', 'quarantined')->limit(1)->forUpdate())) {
            throw new LocalizedException(__('The file matches a quarantined document.'));
        }
        $db->insert($revisions, [
            'attachment_id' => $id,
            'revision_number' => $number,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ] + $file);
    }

    private function resolveProducts(array $skus): array
    {
        $db = $this->resource->getConnection();
        $found = $db->fetchPairs($db->select()
            ->from($this->resource->getTableName('catalog_product_entity'), ['sku', 'entity_id'])
            ->where('sku IN (?)', $skus));
        $missing = array_diff($skus, array_keys($found));
        if ($missing) {
            throw new LocalizedException(__('Check SKU spelling and case. Unknown SKUs include %1.', implode(', ', array_slice($missing, 0, 5))));
        }
        return array_map('intval', array_values($found));
    }

    private function checkScope(array $ids, string $table, string $key): void
    {
        if (!$ids) {
            return;
        }
        $db = $this->resource->getConnection();
        $found = $db->fetchCol($db->select()->from($this->resource->getTableName($table), [$key])
            ->where($key . ' IN (?)', $ids));
        if (array_diff($ids, $found)) {
            throw new LocalizedException(__('A selected store view or customer group no longer exists. Review access.'));
        }
    }
}
