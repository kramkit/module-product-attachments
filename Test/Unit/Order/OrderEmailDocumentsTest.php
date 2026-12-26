<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Order;

use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use KramKit\ProductAttachments\Observer\OrderEmailDocuments;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Url;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Container\InvoiceIdentity;
use Magento\Sales\Model\Order\Email\Container\OrderIdentity;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class OrderEmailDocumentsTest extends TestCase
{
    public function testGuestNativeInvoiceTemplateUsesTheScopedHttpsUrl(): void
    {
        $store = $this->createStub(Store::class);
        $transport = $this->transport($store);
        $documents = $this->createMock(OrderDocuments::class);
        $documents->expects(self::once())->method('emailAccess')->with(77, 3, 'guest@example.test')
            ->willReturn(['guest' => true, 'token' => 'token']);
        $urls = $this->createMock(Url::class);
        $url = 'https://shop.example.test/es/kkattachments/order/index/order_id/77/?access=token';
        $urls->expects(self::once())->method('getUrl')->with('kkattachments/order/index', [
            '_scope' => $store, '_scope_to_url' => true, '_secure' => true, '_nosid' => true,
            'order_id' => 77, '_query' => ['access' => 'token'],
        ])->willReturn($url);

        (new OrderEmailDocuments($documents, $this->config(''), $urls, new NullLogger()))
            ->execute($this->event($transport));

        self::assertSame($url, $transport->getData('kramkit_order_documents_url'));
    }

    public function testGuestLinkIsOmittedWhenMagentoWillSendCopies(): void
    {
        $transport = $this->transport($this->createStub(Store::class));
        $documents = $this->createMock(OrderDocuments::class);
        $documents->expects(self::never())->method('emailAccess');
        $urls = $this->createMock(Url::class);
        $urls->expects(self::never())->method('getUrl');

        (new OrderEmailDocuments($documents, $this->config('staff@example.test'), $urls, new NullLogger()))
            ->execute($this->event($transport));

        self::assertSame('', $transport->getData('kramkit_order_documents_url'));
    }

    public function testGuestOrderLinkIsOmittedWhenOrderEmailCopiesAreConfigured(): void
    {
        $transport = $this->transport($this->createStub(Store::class));
        $documents = $this->createMock(OrderDocuments::class);
        $documents->expects(self::never())->method('emailAccess');
        $urls = $this->createMock(Url::class);
        $urls->expects(self::never())->method('getUrl');

        (new OrderEmailDocuments($documents, $this->config('', 'staff@example.test'), $urls, new NullLogger()))
            ->execute($this->event($transport, 'email_order_set_template_vars_before'));

        self::assertSame('', $transport->getData('kramkit_order_documents_url'));
    }

    public function testAccountOrderLinkUsesTheScopedOrderViewWithCopyRecipients(): void
    {
        $store = $this->createStub(Store::class);
        $transport = $this->transport($store, false);
        $documents = $this->createMock(OrderDocuments::class);
        $documents->expects(self::once())->method('emailAccess')->with(77, 3, 'account@example.test')
            ->willReturn(['guest' => false, 'token' => null]);
        $urls = $this->createMock(Url::class);
        $url = 'https://shop.example.test/sales/order/view/order_id/77/?___store=es';
        $urls->expects(self::once())->method('getUrl')->with('sales/order/view', [
            '_scope' => $store, '_scope_to_url' => true, '_secure' => true, '_nosid' => true,
            'order_id' => 77,
        ])->willReturn($url);

        (new OrderEmailDocuments($documents, $this->config('', 'staff@example.test'), $urls, new NullLogger()))
            ->execute($this->event($transport, 'email_order_set_template_vars_before'));

        self::assertSame($url, $transport->getData('kramkit_order_documents_url'));
    }

    public function testEmailLinkIsOmittedWhenTheGeneratedOriginDoesNotMatch(): void
    {
        $transport = $this->transport($this->createStub(Store::class));
        $documents = $this->createConfiguredStub(OrderDocuments::class, [
            'emailAccess' => ['guest' => true, 'token' => 'token'],
        ]);
        $urls = $this->createConfiguredStub(Url::class, [
            'getUrl' => 'https://other.example.test/kkattachments/order/index/order_id/77/?access=token',
        ]);

        (new OrderEmailDocuments($documents, $this->config(''), $urls, new NullLogger()))
            ->execute($this->event($transport));

        self::assertSame('', $transport->getData('kramkit_order_documents_url'));
    }

    private function transport(Store $store, bool $guest = true): DataObject
    {
        return new DataObject(['order' => $this->createConfiguredStub(Order::class, [
            'getId' => 77,
            'getStoreId' => 3,
            'getStore' => $store,
            'getCustomerEmail' => $guest ? 'guest@example.test' : 'account@example.test',
            'getCustomerIsGuest' => (int) $guest,
        ])]);
    }

    private function event(DataObject $transport, string $name = 'email_invoice_set_template_vars_before'): Observer
    {
        $event = new Event(['transportObject' => $transport]);
        $event->setName($name);
        return new Observer(['event' => $event]);
    }

    private function config(string $invoiceCopyTo, string $orderCopyTo = ''): ScopeConfigInterface
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [InvoiceIdentity::XML_PATH_EMAIL_COPY_TO, ScopeInterface::SCOPE_STORE, 3, $invoiceCopyTo],
            [OrderIdentity::XML_PATH_EMAIL_COPY_TO, ScopeInterface::SCOPE_STORE, 3, $orderCopyTo],
            [Store::XML_PATH_SECURE_BASE_URL, ScopeInterface::SCOPE_STORE, 3, 'https://shop.example.test/'],
        ]);
        return $config;
    }
}
