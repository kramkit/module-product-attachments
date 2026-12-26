<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;

class AccessPreview
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DocumentQuery $documents,
        private readonly DocumentAccess $access
    ) {
    }

    public function preview(int $id, int $storeId, int $groupId): array
    {
        if ($storeId <= 0 || $groupId < 0) {
            return [];
        }
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($this->documents->published($storeId)->where('a.attachment_id = ?', $id));
        if (!$row) {
            return ['reasons' => ['no_published_revision_for_store']];
        }
        return [
            'revision' => (int)$row['revision_number'],
            'title' => $row['local_title'] ?? $row['title'],
            'mode' => $row['access_mode'],
            'reasons' => $this->access->explain($row, $storeId, $groupId, gmdate('Y-m-d'), $row['access_mode']),
        ];
    }
}
