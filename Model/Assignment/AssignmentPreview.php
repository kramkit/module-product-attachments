<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;

class AssignmentPreview
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleMatcher $matcher
    ) {
    }

    /** Simulate the desired direct and rule links with current catalog data, without writing an index. */
    public function describe(array $state): array
    {
        $db = $this->resource->getConnection();
        $products = $this->resource->getTableName('catalog_product_entity');
        $parts = array_map(fn(array $rule): Select => $this->matcher->candidates($rule), $state['rules']);
        if ($state['skus']) {
            $parts[] = $db->select()->from($products, ['product_id' => 'entity_id'])
                ->where('entity_id IN (?)', $state['skus']);
        }
        if (!$parts) {
            $parts[] = $db->select()->from($products, ['product_id' => 'entity_id'])->where('1 = 0');
        }
        $matches = count($parts) === 1 ? reset($parts) : $db->select()->union($parts, Select::SQL_UNION);
        $select = $db->select()->from(['matches' => $matches], []);
        $excluded = $state['excluded_skus'];
        $exclusions = [];
        if ($excluded) {
            $excludedMatches = array_map('intval', $db->fetchCol((clone $select)->columns('product_id')
                ->where('matches.product_id IN (?)', $excluded)));
            $excludedSkus = $db->fetchPairs($db->select()->from($products, ['entity_id', 'sku'])
                ->where('entity_id IN (?)', $excluded)->order('sku ASC'));
            foreach ($excludedSkus as $productId => $sku) {
                $exclusions[] = ['sku' => $sku, 'matched_assignment' => in_array((int)$productId, $excludedMatches, true)];
            }
            $select->where('matches.product_id NOT IN (?)', $excluded);
        }
        $count = (int)$db->fetchOne((clone $select)->columns(new Expression('COUNT(*)')));
        $sample = $db->fetchCol($select->joinInner(['c' => $products], 'c.entity_id = matches.product_id', ['sku'])
            ->order('c.sku ASC')->limit(20));
        return ['matched_count' => $count, 'sample_skus' => $sample, 'excluded_skus' => $exclusions];
    }
}
