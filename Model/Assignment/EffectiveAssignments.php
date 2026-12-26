<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

class EffectiveAssignments
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleMatcher $matcher
    ) {
    }

    /** Distinct product/document pairs, with explicit exclusions taking precedence over all sources. */
    public function links(?array $productIds = null, ?array $attachmentIds = null): Select
    {
        $direct = $this->explicit($productIds, $attachmentIds);
        $rules = $this->ruleLinks($productIds, $attachmentIds);
        foreach ([$direct, $rules] as $select) {
            $select->joinLeft(
                ['e' => $this->resource->getTableName('kramkit_attachment_exclusion')],
                'e.product_id = p.product_id AND e.attachment_id = p.attachment_id',
                []
            )->where('e.attachment_id IS NULL');
        }
        $links = $this->resource->getConnection()->select();
        $links->union([$direct, $rules], Select::SQL_UNION);
        return $links;
    }

    public function explicit(?array $productIds = null, ?array $attachmentIds = null): Select
    {
        return $this->tableLinks('kramkit_attachment_product', $productIds, $attachmentIds);
    }

    public function exclusions(?array $productIds = null, ?array $attachmentIds = null): Select
    {
        return $this->tableLinks('kramkit_attachment_exclusion', $productIds, $attachmentIds);
    }

    /** Preserve excluded matches here for administration and diagnostics. */
    public function ruleLinks(?array $productIds = null, ?array $attachmentIds = null): Select
    {
        $db = $this->resource->getConnection();
        $matches = $db->select()
            ->from(['ri' => $this->resource->getTableName('kramkit_attachment_rule_index')], ['product_id'])
            ->joinInner(
                ['rule' => $this->resource->getTableName('kramkit_attachment_rule')],
                'rule.rule_id = ri.rule_id',
                ['attachment_id']
            )->distinct(true);
        $this->filter($matches, 'ri.product_id', $productIds);
        $this->filter($matches, 'rule.attachment_id', $attachmentIds);
        return $db->select()->from(['p' => $this->matcher->requireLiveMatch($matches)], ['attachment_id', 'product_id']);
    }

    public function hasRules(int $attachmentId): bool
    {
        $db = $this->resource->getConnection();
        return (bool)$db->fetchOne($db->select()
            ->from($this->resource->getTableName('kramkit_attachment_rule'), ['rule_id'])
            ->where('attachment_id = ?', $attachmentId)->limit(1));
    }

    private function tableLinks(string $table, ?array $productIds, ?array $attachmentIds): Select
    {
        $select = $this->resource->getConnection()->select()
            ->from(['p' => $this->resource->getTableName($table)], ['attachment_id', 'product_id']);
        $this->filter($select, 'p.product_id', $productIds);
        $this->filter($select, 'p.attachment_id', $attachmentIds);
        return $select;
    }

    private function filter(Select $select, string $column, ?array $values): void
    {
        if ($values !== null) {
            $values ? $select->where("$column IN (?)", $values) : $select->where('1 = 0');
        }
    }
}
