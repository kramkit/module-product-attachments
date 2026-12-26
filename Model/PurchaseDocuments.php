<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use KramKit\ProductAttachments\Model\Assignment\EffectiveAssignments;
use Magento\Framework\App\ResourceConnection;

class PurchaseDocuments
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DocumentQuery $documents,
        private readonly DocumentAccess $access,
        private readonly Config $config,
        private readonly EffectiveAssignments $assignments
    ) {
    }

    public function snapshotRows(int $productId, int $storeId, int $groupId): array
    {
        if ($productId < 1 || $storeId < 1 || !$this->config->isEnabled($storeId)) {
            return [];
        }
        $rows = $this->resource->getConnection()->fetchAll($this->documents->assigned([$productId], $storeId, 'purchase'));
        return $this->access->select($rows, $storeId, $groupId, 'purchase');
    }

    /** Use the paid parent line for configurable variants, including documents assigned only to the child. */
    public function configurableRows(int $parentId, int $childId, int $storeId, int $groupId): array
    {
        if ($parentId < 1 || $childId < 1 || $parentId === $childId || $storeId < 1 || !$this->config->isEnabled($storeId)) {
            return [];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($this->documents->assigned([$parentId, $childId], $storeId, 'purchase'));
        $eligible = $this->access->select($rows, $storeId, $groupId, 'purchase');
        if (!$eligible) {
            return [];
        }
        $excluded = $db->fetchAll($this->assignments->exclusions([$childId]));
        $byDocument = array_column($eligible, null, 'attachment_id');
        return array_values(array_diff_key($byDocument, array_flip(array_column($excluded, 'attachment_id'))));
    }

    public function fileRow(int $attachmentId, int $revisionId, int $storeId, int $groupId): ?array
    {
        $row = $this->resource->getConnection()->fetchRow($this->documents->historical($attachmentId, $revisionId));
        return $row ? ($this->access->select([$row], $storeId, $groupId, 'purchase')[0] ?? null) : null;
    }
}
