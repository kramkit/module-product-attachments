<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Observer;

use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Url;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Container\InvoiceIdentity;
use Magento\Sales\Model\Order\Email\Container\OrderIdentity;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

class OrderEmailDocuments implements ObserverInterface
{
    public function __construct(
        private readonly OrderDocuments $documents,
        private readonly ScopeConfigInterface $config,
        private readonly Url $url,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $transport = $event->getData('transportObject');
        if (!$transport instanceof DataObject || !$transport->getData('order') instanceof Order) {
            return;
        }

        $transport->setData('kramkit_order_documents_url', '');
        $order = $transport->getData('order');
        $orderId = (int) $order->getId();
        $storeId = (int) $order->getStoreId();
        if ($orderId <= 0 || $storeId <= 0) {
            return;
        }

        try {
            $copyPath = $event->getName() === 'email_invoice_set_template_vars_before'
                ? InvoiceIdentity::XML_PATH_EMAIL_COPY_TO
                : OrderIdentity::XML_PATH_EMAIL_COPY_TO;
            $hasCopies = trim((string) $this->config->getValue($copyPath, ScopeInterface::SCOPE_STORE, $storeId)) !== '';
            if ((int) $order->getCustomerIsGuest() === 1 && $hasCopies) {
                return;
            }

            $base = (string) $this->config->getValue(Store::XML_PATH_SECURE_BASE_URL, ScopeInterface::SCOPE_STORE, $storeId);
            if ($this->secureOrigin($base) === null) {
                return;
            }
            $access = $this->documents->emailAccess($orderId, $storeId, (string) $order->getCustomerEmail());
            if ($access === null || ($access['guest'] && $hasCopies)) {
                return;
            }

            $params = [
                '_scope' => $order->getStore(),
                '_scope_to_url' => true,
                '_secure' => true,
                '_nosid' => true,
                'order_id' => $orderId,
            ];
            if ($access['guest']) {
                $params['_query'] = ['access' => $access['token']];
            }
            $url = $this->url->getUrl($access['guest'] ? 'kkattachments/order/index' : 'sales/order/view', $params);
            if ($this->secureOrigin($url) === $this->secureOrigin($base)) {
                $transport->setData('kramkit_order_documents_url', $url);
            }
        } catch (\Exception) {
            $this->logger->warning('Order document email URL could not be prepared.', ['order_id' => $orderId]);
        }
    }

    private function secureOrigin(string $url): ?string
    {
        $parts = parse_url($url);
        if (strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
        ) {
            return null;
        }
        return strtolower($parts['host']) . ':' . ($parts['port'] ?? 443);
    }
}
