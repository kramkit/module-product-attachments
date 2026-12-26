<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;

class RuleMatcher
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** Validate merchant input and convert attribute codes to stable IDs for indexing. */
    public function resolve(int $categoryId, string $code, int $optionId): array
    {
        $db = $this->resource->getConnection();
        if ($categoryId !== 0 && !$db->fetchOne($db->select()
            ->from($this->resource->getTableName('catalog_category_entity'), ['entity_id'])
            ->where('entity_id = ?', $categoryId))
        ) {
            throw new LocalizedException(__('Category ID %1 does not exist.', $categoryId));
        }
        if ($code === '') {
            return ['category_id' => $categoryId, 'attribute_id' => 0, 'option_id' => 0];
        }
        $attribute = (int)$db->fetchOne($this->eligibleAttributes()
            ->where('ea.attribute_code = ?', $code)
            ->where($this->optionCondition((string)$optionId)));
        if ($attribute === 0) {
            throw new LocalizedException(__('Attribute %1 must be a global select or yes/no attribute with the specified option.', $code));
        }
        return ['category_id' => $categoryId, 'attribute_id' => $attribute, 'option_id' => $optionId];
    }

    /** Index matches using explicit category membership and persisted default-scope attribute values. */
    public function candidates(array $rule): Select
    {
        $db = $this->resource->getConnection();
        $categoryId = (int)$rule['category_id'];
        $attributeId = (int)$rule['attribute_id'];
        $optionId = (int)$rule['option_id'];
        if ($categoryId !== 0) {
            $select = $db->select()->from(
                ['category_product' => $this->resource->getTableName('catalog_category_product')],
                ['product_id']
            )->where('category_product.category_id = ?', $categoryId);
            if ($attributeId !== 0) {
                $select->joinInner(
                    ['attribute_value' => $this->resource->getTableName('catalog_product_entity_int')],
                    'attribute_value.entity_id = category_product.product_id',
                    []
                );
            }
        } else {
            $select = $db->select()->from(
                ['attribute_value' => $this->resource->getTableName('catalog_product_entity_int')],
                ['product_id' => 'entity_id']
            );
        }
        if ($attributeId !== 0) {
            return $select->where('attribute_value.attribute_id = ?', $attributeId)
                ->where('attribute_value.store_id = 0')
                ->where('attribute_value.value = ?', $optionId)
                ->where('EXISTS (' . $this->eligibleAttributes()->where('ea.attribute_id = ?', $attributeId)
                    ->where($this->optionCondition((string)$optionId)) . ')');
        }
        return $categoryId === 0 ? $select->where('1 = 0') : $select;
    }

    /** A stale index row cannot grant access after a catalog category or attribute change. */
    public function requireLiveMatch(Select $select): Select
    {
        $db = $this->resource->getConnection();
        $category = $db->select()->from(
            ['cp' => $this->resource->getTableName('catalog_category_product')],
            ['product_id']
        )->where('cp.category_id = rule.category_id')->where('cp.product_id = ri.product_id');
        $attribute = $this->eligibleAttributes()->where('ea.attribute_id = rule.attribute_id')
            ->where($this->optionCondition('rule.option_id'))
            ->joinInner(
                ['av' => $this->resource->getTableName('catalog_product_entity_int')],
                'av.attribute_id = ea.attribute_id AND av.entity_id = ri.product_id AND av.store_id = 0',
                []
            )->where('av.value = rule.option_id');
        return $select->where('(rule.category_id <> 0 OR rule.attribute_id <> 0)')
            ->where('(rule.category_id = 0 OR EXISTS (' . $category . '))')
            ->where('(rule.attribute_id = 0 OR EXISTS (' . $attribute . '))');
    }

    private function eligibleAttributes(): Select
    {
        $db = $this->resource->getConnection();
        return $db->select()->from(['ea' => $this->resource->getTableName('eav_attribute')], ['attribute_id'])
            ->joinInner(
                ['et' => $this->resource->getTableName('eav_entity_type')],
                'et.entity_type_id = ea.entity_type_id',
                []
            )->joinInner(
                ['ca' => $this->resource->getTableName('catalog_eav_attribute')],
                'ca.attribute_id = ea.attribute_id',
                []
            )->where('et.entity_type_code = ?', Product::ENTITY)
            ->where('ca.is_global = 1')->where('ea.backend_type = ?', 'int');
    }

    /** The expression comes from a typed option ID or a fixed column reference. */
    private function optionCondition(string $option): string
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from(
            ['ao' => $this->resource->getTableName('eav_attribute_option')],
            ['option_id']
        )->where('ao.attribute_id = ea.attribute_id')->where('ao.option_id = ' . $option);
        return "((ea.frontend_input = 'boolean' AND $option IN (0, 1))"
            . " OR (ea.frontend_input = 'select' AND COALESCE(ea.source_model, '') IN ('', "
            . $db->quote(Table::class) . ') AND EXISTS (' . $select . ')))';
    }
}
