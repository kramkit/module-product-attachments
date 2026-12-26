<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use KramKit\ProductAttachments\Model\Assignment\EffectiveAssignments;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

class DocumentQuery
{
    private const FIELDS = [
        'revision_id', 'revision_number', 'file_name', 'file_size', 'mime_type', 'sha256', 'download_count',
        'review_state', 'scan_state', 'is_current', 'file_store_id', 'local_title', 'local_description',
    ];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly EffectiveAssignments $assignments
    ) {
    }

    /** The library displays the newest submission, including drafts awaiting review. */
    public function current(): Select
    {
        return $this->revisions('r.revision_number = a.revision_number');
    }

    /** A withdrawn translation deliberately shadows the fallback until a replacement is approved. */
    public function published(int $storeId): Select
    {
        $db = $this->resource->getConnection();
        $localized = $db->select()->from(['loc' => $this->resource->getTableName('kramkit_attachment_revision')], ['revision_id'])
            ->where('loc.attachment_id = a.attachment_id')->where('loc.file_store_id = ?', $storeId)
            ->where('loc.is_current = 1');
        $local = $db->quoteInto('r.file_store_id = ?', $storeId);
        return $this->revisions('r.is_current = 1')->where(
            '(' . $local . ' OR (r.file_store_id = 0 AND a.require_translation = 0 AND NOT EXISTS (' . $localized . ')))'
        );
    }

    public function assigned(array $ids, int $storeId, string $mode): Select
    {
        return $this->published($storeId)->joinInner(
            ['p' => $this->assignments->links($ids)],
            'p.attachment_id = a.attachment_id',
            ['product_id']
        )->where('a.is_active = 1')->where('a.access_mode = ?', $mode)
            ->order(['a.sort_order ASC', 'a.attachment_id ASC']);
    }

    public function historical(int $id, int $revision): Select
    {
        return $this->revisions('r.revision_id = ' . $revision)
            ->columns(['storage_key'], 'r')->where('a.attachment_id = ?', $id);
    }

    private function revisions(string $condition): Select
    {
        $fields = self::FIELDS;
        $columns = ['attachment_id', 'lock_version', 'title', 'description', 'document_type', 'is_active',
            'sort_order', 'valid_from', 'valid_until', 'store_ids', 'group_ids', 'access_mode',
            'require_translation', 'updated_at'];
        return $this->resource->getConnection()->select()
            ->from(['a' => $this->resource->getTableName('kramkit_attachment')], $columns)
            ->joinInner(
                ['r' => $this->resource->getTableName('kramkit_attachment_revision')],
                'r.attachment_id = a.attachment_id AND ' . $condition,
                $fields
            );
    }
}
