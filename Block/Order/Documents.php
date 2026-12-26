<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Order;

use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use Magento\Customer\Model\Session;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class Documents extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly StoreManagerInterface $stores,
        private readonly OrderDocuments $documents,
        private readonly ResolverInterface $locale,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isGuestView(): bool
    {
        return $this->hasData('guest_token');
    }

    public function language(): string
    {
        return str_replace('_', '-', $this->locale->getLocale());
    }

    public function documents(): array
    {
        if ($this->isGuestView()) {
            return $this->getData('authorized_documents');
        }
        $order = $this->registry->registry('current_order');
        if (!$this->session->isLoggedIn() || !$order instanceof Order) {
            return [];
        }

        return $this->documents->forAccount(
            (int) $order->getId(),
            (int) $this->stores->getStore()->getId(),
            (int) $this->session->getCustomerId()
        );
    }

    public function downloadUrl(int $id): string
    {
        $orderId = $this->isGuestView() ? $this->getData('order_id') : $this->registry->registry('current_order')->getId();
        $params = ['order_id' => (int) $orderId, 'document_id' => $id, '_nosid' => true, '_scope_to_url' => true];
        if ($this->isGuestView()) {
            $params['_query'] = ['access' => $this->getData('guest_token')];
            $params['_secure'] = true;
        }
        $url = $this->getUrl('kkattachments/order/download', $params);
        if (!$this->isGuestView()) {
            return $url;
        }

        // Keep guest credentials on the origin of the authorized page.
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if (!str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return '';
        }
        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
