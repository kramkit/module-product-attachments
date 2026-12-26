<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Product;

use Magento\Framework\View\Element\Template;

class DocumentCenter extends Template
{
    public function getSearchUrl(): string
    {
        return $this->getUrl('kkattachments/document/center', [
            '_scope_to_url' => true,
            '_nosid' => true,
        ]);
    }
}
