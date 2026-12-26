<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use KramKit\ProductAttachments\Model\Storage\Scanner;
use Magento\Framework\Exception\LocalizedException;

/** Authorization shared by catalog, headless, entitlement and preview paths. */
class DocumentAccess
{
    public function __construct(
        private readonly Config $config,
        private readonly Publication $publication,
        private readonly Scanner $scanner
    ) {
    }

    public function explain(array $row, int $storeId, int $groupId, string $utcDay, string $mode = 'catalog'): array
    {
        $reasons = [];
        if (!$this->config->isEnabled($storeId)) {
            $reasons[] = 'store_disabled';
        }
        if ($row['access_mode'] !== $mode || !in_array($mode, ['catalog', 'purchase'], true)) {
            $reasons[] = 'access_mode';
        }
        if ($row['review_state'] !== 'approved') {
            $reasons[] = 'review_' . $row['review_state'];
        }
        if (!in_array($row['scan_state'], $this->scanner->required() ? ['clean'] : ['unscanned', 'clean'], true)) {
            $reasons[] = 'scan_required_or_blocked';
        }
        $fileStore = (int)$row['file_store_id'];
        if ($fileStore !== $storeId && ($fileStore !== 0 || (int)$row['require_translation'] !== 0)) {
            $reasons[] = 'missing_translation';
        }
        if (!$this->publication->allows($row, $storeId, $groupId, $utcDay)) {
            if ((int)$row['is_active'] !== 1) {
                $reasons[] = 'inactive';
            }
            if ($row['valid_from'] && $utcDay < $row['valid_from']) {
                $reasons[] = 'scheduled';
            }
            if ($row['valid_until'] && $utcDay > $row['valid_until']) {
                $reasons[] = 'expired';
            }
            try {
                $stores = $this->publication->decode($row['store_ids'], 1);
                $groups = $this->publication->decode($row['group_ids'], 0);
                if ($storeId < 1 || ($stores && !in_array($storeId, $stores, true))) {
                    $reasons[] = 'store';
                }
                if ($groupId < 0 || ($groups && !in_array($groupId, $groups, true))) {
                    $reasons[] = 'customer_group';
                }
            } catch (LocalizedException) {
                $reasons[] = 'invalid_scope';
            }
            if (!$reasons) {
                $reasons[] = 'not_published';
            }
        }
        return $reasons;
    }

    public function select(array $rows, int $storeId, int $groupId, string $mode = 'catalog'): array
    {
        $result = [];
        $day = gmdate('Y-m-d');
        foreach ($rows as $row) {
            if ($this->explain($row, $storeId, $groupId, $day, $mode)) {
                continue;
            }
            if ((int)$row['file_store_id'] !== 0) {
                $row['title'] = $row['local_title'];
                $row['description'] = $row['local_description'] ?? '';
            }
            $result[] = $row;
        }
        return $result;
    }
}
