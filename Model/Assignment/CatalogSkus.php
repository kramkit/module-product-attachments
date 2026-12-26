<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class CatalogSkus
{
    public const LIMIT = 500;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** Resolve SKUs with case-sensitive comparison even on a case-insensitive database. */
    public function resolve(array $skus): array
    {
        $found = $this->lookup($skus);
        $missing = array_diff($skus, array_keys($found));
        if ($missing) {
            throw new LocalizedException(__('Check SKU spelling and case. Unknown SKUs include %1.', implode(', ', array_slice($missing, 0, 5))));
        }
        $ids = array_values($found);
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public function lookup(array $skus): array
    {
        if (count($skus) > self::LIMIT) {
            throw new LocalizedException(__('Use no more than %1 SKUs per assignment list.', self::LIMIT));
        }
        foreach ($skus as $sku) {
            if (!is_string($sku) || $sku === '' || trim($sku) !== $sku
                || !mb_check_encoding($sku, 'UTF-8') || mb_strlen($sku) > 64 || preg_match('/[\x00-\x1f\x7f]/', $sku)
            ) {
                throw new LocalizedException(__('Each SKU must contain 1 to 64 valid characters without surrounding spaces.'));
            }
        }
        if (!$skus) {
            return [];
        }
        $db = $this->resource->getConnection();
        $found = $db->fetchPairs($db->select()->from(
            $this->resource->getTableName('catalog_product_entity'),
            ['sku', 'entity_id']
        )->where('sku IN (?)', $skus));
        return array_map('intval', array_intersect_key($found, array_flip($skus)));
    }
}
