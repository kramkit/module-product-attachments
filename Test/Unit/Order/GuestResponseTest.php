<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Order;

use KramKit\ProductAttachments\Block\Order\Documents;
use KramKit\ProductAttachments\Controller\Document\PrivateResponse;
use KramKit\ProductAttachments\Controller\Order\Download;
use KramKit\ProductAttachments\Controller\Order\Index;
use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\View\Element\BlockFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class GuestResponseTest extends TestCase
{
    public function testAuthorizedGuestPageUsesPrivateHeadersAndNoScriptPolicy(): void
    {
        $request = $this->request(true);
        $response = $this->response();
        $rows = [['title' => 'Manual', 'entitlement_id' => 15]];
        $documents = $this->createMock(OrderDocuments::class);
        $documents->expects(self::once())->method('forGuest')->with(77, 3, 'token')->willReturn($rows);
        $block = $this->getMockBuilder(Documents::class)->disableOriginalConstructor()
            ->onlyMethods(['toHtml'])->getMock();
        $block->expects(self::once())->method('toHtml')->willReturn('<main>Manual</main>');
        $blocks = $this->createMock(BlockFactory::class);
        $blocks->expects(self::once())->method('createBlock')->with(Documents::class)->willReturn($block);
        $controller = new Index($request, $this->stores(), $documents, $blocks, $this->privateResponse($request, $response));

        $controller->execute()->renderResult($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('<main>Manual</main>', $response->getContent());
        self::assertSame('kramkit.order.documents.guest', $block->getNameInLayout());
        self::assertSame($rows, $block->getData('authorized_documents'));
        self::assertSame('token', $block->getData('guest_token'));
        self::assertStringContainsString("default-src 'none'", $response->getHeader('Content-Security-Policy')->getFieldValue());
        $this->assertGuestHeaders($response);
    }

    public function testGuestDownloadsFailClosedOnHttpAndUsePrivateHeadersOnHttps(): void
    {
        $documents = $this->createMock(OrderDocuments::class);
        $documents->expects(self::once())->method('download')->with(77, 3, 15, null, 'token', true)
            ->willReturn(['content' => '%PDF', 'file_name' => 'Manual.pdf', 'mime_type' => 'application/pdf']);
        foreach ([false, true] as $secure) {
            $request = $this->request($secure);
            $response = $this->response();
            $controller = new Download(
                $request,
                $this->createStub(Session::class),
                $this->stores(),
                $documents,
                $this->privateResponse($request, $response)
            );
            $controller->execute()->renderResult($response);
            self::assertSame($secure ? 200 : 404, $response->getStatusCode());
            self::assertSame($secure ? '%PDF' : 'Document not found.', $response->getContent());
            $this->assertGuestHeaders($response);
        }
    }

    private function request(bool $secure): Request
    {
        $request = $this->createConfiguredStub(Request::class, ['isSecure' => $secure, 'isHead' => false]);
        $request->method('getQueryValue')->willReturnMap([['access', null, 'token']]);
        $request->method('getParam')->willReturnMap([['order_id', null, '77'], ['document_id', null, '15']]);
        return $request;
    }

    private function response(): Response
    {
        return (new \ReflectionClass(Response::class))->newInstanceWithoutConstructor();
    }

    private function privateResponse(Request $request, Response $response): PrivateResponse
    {
        return new PrivateResponse($this->createConfiguredStub(RawFactory::class, ['create' => new Raw()]), $response, $request);
    }

    private function stores(): StoreManagerInterface
    {
        return $this->createConfiguredStub(StoreManagerInterface::class, [
            'getStore' => $this->createConfiguredStub(StoreInterface::class, ['getId' => 3]),
        ]);
    }

    private function assertGuestHeaders(Response $response): void
    {
        self::assertSame('no-referrer', $response->getHeader('Referrer-Policy')->getFieldValue());
        self::assertSame('noindex, nofollow', $response->getHeader('X-Robots-Tag')->getFieldValue());
        self::assertStringContainsString('no-store', $response->getHeader('Cache-Control')->getFieldValue());
        self::assertTrue($response->getMetadata('NotCacheable'));
    }
}
