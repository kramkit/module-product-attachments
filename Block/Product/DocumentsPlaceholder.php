<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Product;

use KramKit\ProductAttachments\Model\Config;
use Magento\Catalog\Block\Product\View\Description;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template\Context;

class DocumentsPlaceholder extends Description
{
    public function __construct(
        Context $context,
        Registry $registry,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $registry, $data);
    }

    /** Add the assets only on store views that publish product documents. */
    protected function _prepareLayout()
    {
        if ($this->config->isEnabled()) {
            $this->pageConfig->addPageAsset('KramKit_ProductAttachments::css/documents.css');
            $this->pageConfig->addPageAsset(
                'KramKit_ProductAttachments::js/documents.js',
                ['attributes' => ['defer' => 'defer']]
            );
        }
        return parent::_prepareLayout();
    }

    public function getDocumentsUrl(): string
    {
        return $this->getUrl('kkattachments/document/index', [
            'product_id' => (int) $this->getProduct()->getId(),
            '_scope_to_url' => true,
            '_nosid' => true,
        ]);
    }

    public function getVariantParentId(): int
    {
        $product = $this->getProduct();
        return $product->getTypeId() === 'configurable' ? (int) $product->getId() : 0;
    }

    protected function _toHtml()
    {
        if (!$this->config->isEnabled() || !$this->_coreRegistry->registry('product')?->getId()) {
            return '';
        }

        return parent::_toHtml();
    }
}
