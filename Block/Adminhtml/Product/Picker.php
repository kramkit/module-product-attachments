<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Adminhtml\Product;

use KramKit\ProductAttachments\Model\Assignment\EffectiveAssignments;
use KramKit\ProductAttachments\Model\Library;
use Magento\Backend\Block\Template;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;

class Picker extends Template
{
    private ?array $sources = null;

    public function __construct(
        Template\Context $context,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly ResourceConnection $resource,
        private readonly EffectiveAssignments $assignments,
        private readonly Library $library,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function productId(): int
    {
        $product = $this->registry->registry('current_product');
        return $product instanceof Product ? (int)$product->getId() : 0;
    }

    public function canView(): bool
    {
        return $this->productId() > 0 && $this->authorization->isAllowed('Magento_Catalog::products')
            && $this->authorization->isAllowed('KramKit_ProductAttachments::view');
    }

    public function canManage(): bool
    {
        return $this->canView() && $this->authorization->isAllowed('KramKit_ProductAttachments::manage');
    }

    public function storeId(): int
    {
        $product = $this->registry->registry('current_product');
        return $product instanceof Product ? (int)$product->getStoreId() : 0;
    }

    public function searchText(): string
    {
        $term = $this->getRequest()->getParam('attachment_query');
        return is_string($term) && mb_check_encoding($term, 'UTF-8') ? mb_substr(trim($term), 0, 200) : '';
    }

    public function matchedDocuments(): array
    {
        $sources = $this->sources();
        if (!$sources) {
            return [];
        }
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName('kramkit_attachment'), [
            'attachment_id', 'lock_version', 'title',
        ])->where('attachment_id IN (?)', array_keys($sources))->order(['title ASC', 'attachment_id ASC'])->limit(100));
    }

    public function pickerResults(): array
    {
        if (!$this->canManage()) {
            return [];
        }
        return $this->library->search($this->searchText(), 1, 25, $this->productId())['items'];
    }

    public function sources(): array
    {
        if (!$this->canView()) {
            return [];
        }
        if ($this->sources === null) {
            $this->sources = [];
            $db = $this->resource->getConnection();
            $product = [$this->productId()];
            $selects = [
                'explicit' => $this->assignments->explicit($product),
                'rule' => $this->assignments->ruleLinks($product),
                'exclusion' => $this->assignments->exclusions($product),
            ];
            foreach ($selects as $kind => $select) {
                foreach ($db->fetchAll($select) as $match) {
                    $this->sources[(int)$match['attachment_id']][] = $kind;
                }
            }
        }
        return $this->sources;
    }
}
