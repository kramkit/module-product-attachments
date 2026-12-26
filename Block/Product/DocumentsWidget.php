<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Product;

use KramKit\ProductAttachments\Model\Config;
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;

class DocumentsWidget extends Template implements BlockInterface
{
    public function __construct(
        Template\Context $context,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('KramKit_ProductAttachments::product/placeholder.phtml');
    }

    public function getDocumentsUrl(): string
    {
        return $this->getUrl('kkattachments/document/center', [
            '_query' => ['sku' => trim((string) $this->getData('sku'))],
            '_scope_to_url' => true,
            '_nosid' => true,
        ]);
    }

    public function getVariantParentId(): int
    {
        return 0;
    }

    protected function _toHtml()
    {
        $sku = $this->getData('sku');
        if (!$this->config->isEnabled() || !is_string($sku) || trim($sku) === '') {
            return '';
        }

        return parent::_toHtml();
    }
}
