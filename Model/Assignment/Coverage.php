<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use KramKit\ProductAttachments\Model\DocumentAccess;
use KramKit\ProductAttachments\Model\DocumentQuery;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Product as ProductHelper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class Coverage
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CatalogSkus $catalog,
        private readonly EffectiveAssignments $assignments,
        private readonly DocumentQuery $documents,
        private readonly DocumentAccess $access,
        private readonly ProductRepositoryInterface $products,
        private readonly ProductHelper $productHelper
    ) {
    }

    /** Explain exact-SKU assignment and direct catalog eligibility in the specified audience. */
    public function inspect(array $skus, int $storeId, int $groupId, string $utcDay): array
    {
        $db = $this->resource->getConnection();
        $websiteId = (int)$db->fetchOne($db->select()->from($this->resource->getTableName('store'), ['website_id'])
            ->where('store_id = ?', $storeId)->where('is_active = 1'));
        $groupExists = $db->fetchOne($db->select()->from($this->resource->getTableName('customer_group'), ['COUNT(*)'])
            ->where('customer_group_id = ?', $groupId));
        if ($websiteId < 1 || !(int)$groupExists) {
            throw new LocalizedException(__('Choose an active storefront and an existing customer group.'));
        }
        $found = $this->catalog->lookup($skus);
        $productIds = array_values($found);
        $matches = [];
        $attachmentIds = [];
        $sources = [
            'explicit' => $this->assignments->explicit($productIds),
            'rule' => $this->assignments->ruleLinks($productIds),
            'exclusion' => $this->assignments->exclusions($productIds),
        ];
        foreach ($sources as $kind => $select) {
            foreach ($db->fetchAll($select) as $pair) {
                $id = (int)$pair['attachment_id'];
                $matches[(int)$pair['product_id']][$id][] = $kind;
                $attachmentIds[$id] = $id;
            }
        }
        $published = [];
        if ($attachmentIds) {
            foreach ($db->fetchAll($this->documents->published($storeId)->where('a.attachment_id IN (?)', $attachmentIds)) as $row) {
                $published[(int)$row['attachment_id']] = $row;
            }
        }
        $results = [];
        foreach (array_unique($skus) as $sku) {
            $productId = $found[$sku] ?? null;
            if ($productId === null) {
                $results[] = ['sku' => $sku, 'errors' => ['unknown_sku'], 'attachments' => []];
                continue;
            }
            $productDenials = $this->productDenials($productId, $storeId, $websiteId);
            $items = [];
            $links = $matches[$productId] ?? [];
            ksort($links, SORT_NUMERIC);
            foreach ($links as $attachmentId => $kinds) {
                $row = $published[$attachmentId] ?? null;
                $denials = $productDenials;
                if (in_array('exclusion', $kinds, true)) {
                    $denials[] = 'explicit_sku_exclusion';
                }
                if ($row === null) {
                    $denials[] = 'no_published_file_for_store';
                } else {
                    $denials = array_merge($denials, $this->access->explain($row, $storeId, $groupId, $utcDay));
                }
                $items[] = [
                    'attachment_id' => $attachmentId,
                    'sources' => $kinds,
                    'available' => !$denials,
                    'denials' => $denials,
                ];
            }
            $results[] = ['sku' => $sku, 'product_denials' => $productDenials, 'attachments' => $items];
        }
        return $results;
    }

    private function productDenials(int $productId, int $storeId, int $websiteId): array
    {
        try {
            $product = $this->products->getById($productId, false, $storeId);
        } catch (NoSuchEntityException) {
            return ['missing_product'];
        }
        if (!$product instanceof Product) {
            return ['missing_product'];
        }
        $denials = [];
        if (!in_array($websiteId, array_map('intval', $product->getWebsiteIds()), true)) {
            $denials[] = 'product_unavailable_on_website';
        }
        if (!$this->productHelper->canShow($product)) {
            $denials[] = 'product_unavailable_as_catalog_page';
        }
        return $denials;
    }
}
