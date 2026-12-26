<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use KramKit\ProductAttachments\Model\ChangeLog;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class AssignmentEditor
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleIndexer $indexer,
        private readonly ChangeLog $changes
    ) {
    }

    public function versions(array $ids, bool $lock): array
    {
        if (!$ids) {
            return [];
        }
        $db = $this->resource->getConnection();
        return $db->fetchPairs($db->select()->from($this->table('kramkit_attachment'), ['attachment_id', 'lock_version'])
            ->where('attachment_id IN (?)', $ids)->order('attachment_id ASC')->forUpdate($lock));
    }

    public function state(int $id, bool $lock): array
    {
        $db = $this->resource->getConnection();
        $fields = ['category_id', 'attribute_id', 'option_id'];
        $rules = $db->fetchAll($db->select()->from($this->table('kramkit_attachment_rule'), $fields)
            ->where('attachment_id = ?', $id)->order($fields)->forUpdate($lock));
        return [
            'external_id' => (string)$db->fetchOne($db->select()->from($this->table('kramkit_attachment_assignment_key'), ['external_id'])
                ->where('attachment_id = ?', $id)->forUpdate($lock)),
            'skus' => $this->readProducts('kramkit_attachment_product', $id, $lock),
            'excluded_skus' => $this->readProducts('kramkit_attachment_exclusion', $id, $lock),
            'rules' => array_map(static fn(array $rule): array => array_map('intval', $rule), $rules),
        ];
    }

    public function keyOwner(string $key): int
    {
        $db = $this->resource->getConnection();
        return (int)$db->fetchOne($db->select()->from($this->table('kramkit_attachment_assignment_key'), ['attachment_id'])
            ->where('external_id = ?', $key));
    }

    public function verifyVersion(int $current, int $submitted): void
    {
        if ($current !== $submitted || $current >= 4294967295) {
            throw new LocalizedException(__('Someone changed this document. Reload it and review its current version.'));
        }
    }

    /** Apply only assignment changes, with the document row locked by the caller. */
    public function change(
        int $id,
        int $version,
        array $before,
        array $after,
        string $runId,
        string $action,
        ?int $actorId = null
    ): void {
        $db = $this->resource->getConnection();
        if ($before['external_id'] !== $after['external_id']) {
            $key = $this->table('kramkit_attachment_assignment_key');
            $db->delete($key, ['attachment_id = ?' => $id]);
            if ($after['external_id'] !== '') {
                $db->insert($key, ['attachment_id' => $id, 'external_id' => $after['external_id']]);
            }
        }
        foreach (['skus' => 'kramkit_attachment_product', 'excluded_skus' => 'kramkit_attachment_exclusion'] as $field => $table) {
            $this->changeProducts($table, $id, $before[$field], $after[$field]);
        }
        if ($before['rules'] !== $after['rules']) {
            $table = $this->table('kramkit_attachment_rule');
            $db->delete($table, ['attachment_id = ?' => $id]);
            if ($after['rules']) {
                $db->insertMultiple($table, array_map(
                    static fn(array $rule): array => ['attachment_id' => $id] + $rule,
                    $after['rules']
                ));
                $this->indexer->rebuild($id);
            }
        }
        $db->update($this->table('kramkit_attachment'), [
            'lock_version' => $version + 1,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], ['attachment_id = ?' => $id]);
        $db->insert($this->table('kramkit_attachment_assignment_change'), [
            'run_id' => $runId,
            'attachment_id' => $id,
            'lock_version' => $version + 1,
            'before_state' => json_encode($before, JSON_THROW_ON_ERROR),
            'after_state' => json_encode($after, JSON_THROW_ON_ERROR),
        ]);
        $this->changes->record($id, $action, $version + 1, $actorId, ['run_id' => $runId]);
    }

    public function setExplicit(int $id, int $version, int $productId, bool $assign, int $actorId): bool
    {
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $current = $this->versions([$id], true)[$id] ?? null;
            if ($current === null) {
                throw new NoSuchEntityException(__('This attachment no longer exists.'));
            }
            $this->verifyVersion((int)$current, $version);
            $exists = $db->fetchOne($db->select()->from($this->table('catalog_product_entity'), ['entity_id'])
                ->where('entity_id = ?', $productId)->limit(1));
            if (!$exists) {
                throw new NoSuchEntityException(__('This product no longer exists.'));
            }
            $before = $this->state($id, true);
            $after = $before;
            $isAssigned = in_array($productId, $before['skus'], true);
            if ($assign && in_array($productId, $before['excluded_skus'], true)) {
                throw new LocalizedException(__('This SKU is explicitly excluded. Review the assignment exclusions before linking it.'));
            }
            if ($assign !== $isAssigned) {
                $after['skus'] = $assign
                    ? [...$before['skus'], $productId]
                    : array_values(array_diff($before['skus'], [$productId]));
                sort($after['skus'], SORT_NUMERIC);
                $this->verifyState($after);
                $this->change($id, $version, $before, $after, $this->runId(), 'assignment_picker', $actorId);
            }
            $db->commit();
            return $assign !== $isAssigned;
        } catch (\Throwable $error) {
            if ($db->getTransactionLevel() > 0) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public function verifyState(array $state): void
    {
        if (!$state['rules'] && !$state['skus']) {
            throw new LocalizedException(__('Keep at least one explicit SKU or assignment rule.'));
        }
        if (count($state['skus']) > CatalogSkus::LIMIT) {
            throw new LocalizedException(__('Use no more than %1 explicit SKUs.', CatalogSkus::LIMIT));
        }
    }

    public function priorChanges(string $runId): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->table('kramkit_attachment_assignment_change'))
            ->where('run_id = ?', $runId)->order('attachment_id ASC'));
    }

    public function runId(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function readProducts(string $table, int $id, bool $lock): array
    {
        $db = $this->resource->getConnection();
        return array_map('intval', $db->fetchCol($db->select()->from($this->table($table), ['product_id'])
            ->where('attachment_id = ?', $id)->order('product_id ASC')->forUpdate($lock)));
    }

    private function changeProducts(string $table, int $id, array $before, array $after): void
    {
        $db = $this->resource->getConnection();
        $table = $this->table($table);
        $removed = array_diff($before, $after);
        if ($removed) {
            $db->delete($table, ['attachment_id = ?' => $id, 'product_id IN (?)' => $removed]);
        }
        $added = array_values(array_diff($after, $before));
        if ($added) {
            $db->insertMultiple($table, array_map(
                static fn(int $product): array => ['attachment_id' => $id, 'product_id' => $product],
                $added
            ));
        }
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
