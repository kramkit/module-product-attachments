<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->config->isSetFlag('kramkit_product_attachments/general/enabled', ScopeInterface::SCOPE_STORE, $storeId);
    }
}
