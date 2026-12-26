<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storefront;

use KramKit\ProductAttachments\Block\Product\DocumentList;
use KramKit\ProductAttachments\Controller\Document\Download;
use KramKit\ProductAttachments\Controller\Document\Fragment;
use KramKit\ProductAttachments\Controller\Document\Index;
use KramKit\ProductAttachments\Controller\Document\PrivateResponse;
use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\BlockFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use PHPUnit\Framework\TestCase;

class DocumentResponseTest extends TestCase
{
    public function testDownloadUsesPrivateHeadersAndAnEncodedFilename(): void
    {
        $request = $this->request();
        $response = $this->response();
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('download')->with(17, 23, 31, true, 0)->willReturn([
            'content' => '%PDF',
            'file_name' => "Données \"2026\"\r\n.pdf",
            'mime_type' => 'application/pdf',
        ]);
        $controller = new Download($request, $documents, $this->privateResponse($request, $response));
        $controller->execute()->renderResult($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('%PDF', $response->getContent());
        self::assertSame('4', $response->getHeader('Content-Length')->getFieldValue());
        self::assertSame('application/pdf', $response->getHeader('Content-Type')->getFieldValue());
        self::assertSame(
            'attachment; filename="Donn_es _2026_.pdf"; filename*=UTF-8\'\'Donn%C3%A9es%20%222026%22.pdf',
            $response->getHeader('Content-Disposition')->getFieldValue()
        );
        $this->assertPrivateHeaders($response);
    }

    public function testHeadUsesAuthorizationWithoutCountingAndLeavesLengthToMagento(): void
    {
        $request = $this->request(true, variant: '29');
        $response = $this->response();
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('download')->with(17, 23, 31, false, 29)->willReturn([
            'content' => '%PDF',
            'file_name' => 'Guide.pdf',
            'mime_type' => 'application/pdf',
        ]);
        $controller = new Download($request, $documents, $this->privateResponse($request, $response));
        $controller->execute()->renderResult($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->getHeader('Content-Length'));
        $this->assertPrivateHeaders($response);
    }

    public function testAnInvalidIdAndDeniedDownloadUseTheSameGenericResponse(): void
    {
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('download')->with(17, 23, 31, true, 0)
            ->willThrowException(new NoSuchEntityException(__('Internal policy detail.')));
        foreach (['17', '17a'] as $productId) {
            $request = $this->request(false, $productId);
            $response = $this->response();
            $controller = new Download($request, $documents, $this->privateResponse($request, $response));
            $controller->execute()->renderResult($response);

            self::assertSame(404, $response->getStatusCode());
            self::assertSame('Document not found.', $response->getContent());
            self::assertFalse($response->getHeader('Content-Disposition'));
            $this->assertPrivateHeaders($response);
        }
    }

    public function testHeadDenialsOmitTheBody(): void
    {
        $request = $this->request(true);
        $response = $this->response();
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProduct')->with(17, 0)
            ->willThrowException(new NoSuchEntityException());
        $documents->expects($this->once())->method('download')->with(17, 23, 31, false, 0)
            ->willThrowException(new NoSuchEntityException());
        $privateResponse = $this->privateResponse($request, $response);
        $controllers = [
            new Download($request, $documents, $privateResponse),
            new Index(
                $request,
                $documents,
                $privateResponse,
                $this->createStub(Fragment::class),
                $this->createStub(PageFactory::class)
            ),
        ];

        foreach ($controllers as $controller) {
            $controller->execute()->renderResult($response);
            self::assertSame(404, $response->getStatusCode());
            self::assertSame('', $response->getContent());
            $this->assertPrivateHeaders($response);
        }
    }

    public function testPopulatedFragmentHasAStableLayoutNameForTemplatePlugins(): void
    {
        $request = $this->request(false, '17', '1');
        $response = $this->response();
        $block = $this->getMockBuilder(DocumentList::class)->disableOriginalConstructor()
            ->onlyMethods(['toHtml'])->getMock();
        $block->expects(self::once())->method('toHtml')->willReturnCallback(static function () use ($block): string {
            self::assertSame('kramkit.product.attachments.fragment', $block->getNameInLayout());
            self::assertSame(17, $block->getData('product_id'));
            self::assertSame(13, $block->getData('variant_id'));
            return '<section>Product documents</section>';
        });
        $factory = $this->createStub(BlockFactory::class);
        $factory->method('createBlock')->willReturn($block);
        $fragment = new Fragment($factory, $this->privateResponse($request, $response));
        $fragment->render(17, 13, [['revision_id' => 1]])->renderResult($response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('<section>Product documents</section>', $response->getContent());
        $this->assertPrivateHeaders($response);
    }

    public function testEmptyFragmentReturnsNoContent(): void
    {
        $request = $this->request(false, '17', '1');
        $response = $this->response();
        $privateResponse = $this->privateResponse($request, $response);
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProduct')->with(17, 0)->willReturn([]);
        $controller = new Index(
            $request,
            $documents,
            $privateResponse,
            new Fragment($this->createStub(BlockFactory::class), $privateResponse),
            $this->createStub(PageFactory::class)
        );
        $controller->execute()->renderResult($response);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        $this->assertPrivateHeaders($response);
    }

    public function testStandaloneEmptyListShowsAnEmptyStateAndReturnLink(): void
    {
        $request = $this->request();
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProduct')->with(17, 0)->willReturn([]);
        $block = $this->getMockBuilder(DocumentList::class)->disableOriginalConstructor()
            ->onlyMethods(['getUrl'])->getMock();
        $block->expects($this->once())->method('getUrl')->with('catalog/product/view', [
            'id' => 17,
            '_scope_to_url' => true,
            '_nosid' => true,
        ])->willReturn('/catalog/product/view/id/17/');
        $block->setData('standalone_page', true);
        $layout = $this->createMock(LayoutInterface::class);
        $layout->expects($this->once())->method('getBlock')->with('kramkit.product.attachments.list')
            ->willReturn($block);
        $title = $this->createMock(Title::class);
        $title->expects($this->once())->method('set')->with(__('Product documents'));
        $config = $this->createStub(Config::class);
        $config->method('getTitle')->willReturn($title);
        $page = $this->createStub(Page::class);
        $page->method('getLayout')->willReturn($layout);
        $page->method('getConfig')->willReturn($config);
        $pages = $this->createStub(PageFactory::class);
        $pages->method('create')->willReturn($page);
        $controller = new Index(
            $request,
            $documents,
            $this->privateResponse($request, $this->response()),
            $this->createStub(Fragment::class),
            $pages
        );

        self::assertSame($page, $controller->execute());
        $escaper = $this->getMockBuilder(Escaper::class)->onlyMethods(['escapeHtmlAttr', 'escapeUrl'])->getMock();
        $escaper->expects($this->once())->method('escapeHtmlAttr')
            ->willReturnCallback(static fn ($value) => htmlspecialchars((string) $value));
        $escaper->expects($this->once())->method('escapeUrl')->with('/catalog/product/view/id/17/')
            ->willReturn('/catalog/product/view/id/17/');
        ob_start();
        try {
            require dirname(__DIR__, 3) . '/view/frontend/templates/product/documents.phtml';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        self::assertStringContainsString('No documents are available for this product.', $html);
        self::assertStringContainsString('href="/catalog/product/view/id/17/"', $html);
    }

    public function testVariantListCarriesParentAndVariantThroughTheFragment(): void
    {
        $request = $this->request(fragment: '1', variant: '29');
        $response = $this->response();
        $rows = [['attachment_id' => 23, 'revision_id' => 31]];
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProduct')->with(17, 29)->willReturn($rows);
        $fragment = $this->createMock(Fragment::class);
        $fragment->expects($this->once())->method('render')->with(17, 29, $rows)->willReturn(new Raw());
        $controller = new Index(
            $request,
            $documents,
            $this->privateResponse($request, $response),
            $fragment,
            $this->createStub(PageFactory::class)
        );

        self::assertInstanceOf(Raw::class, $controller->execute());
    }

    public function testInvalidVariantDoesNotFallBackToTheParent(): void
    {
        $request = $this->request(variant: '0');
        $response = $this->response();
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->never())->method('forProduct');
        $documents->expects($this->never())->method('download');
        $privateResponse = $this->privateResponse($request, $response);
        $list = new Index(
            $request,
            $documents,
            $privateResponse,
            $this->createStub(Fragment::class),
            $this->createStub(PageFactory::class)
        );
        $download = new Download($request, $documents, $privateResponse);
        foreach ([$list, $download] as $controller) {
            $controller->execute()->renderResult($response);
            self::assertSame(404, $response->getStatusCode());
            $this->assertPrivateHeaders($response);
        }
    }

    private function request(
        bool $head = false,
        string $productId = '17',
        ?string $fragment = null,
        ?string $variant = null
    ): Request {
        $request = $this->createStub(Request::class);
        $request->method('isHead')->willReturn($head);
        $request->method('getQueryValue')->willReturnMap([['fragment', null, $fragment]]);
        $request->method('getParam')->willReturnMap([
            ['product_id', null, $productId],
            ['attachment_id', null, '23'],
            ['revision_id', null, '31'],
            ['variant_id', null, $variant],
        ]);
        return $request;
    }

    private function response(): Response
    {
        return (new \ReflectionClass(Response::class))->newInstanceWithoutConstructor();
    }

    private function privateResponse(Request $request, Response $response): PrivateResponse
    {
        $factory = $this->createStub(RawFactory::class);
        $factory->method('create')->willReturnCallback(static fn (): Raw => new Raw());
        return new PrivateResponse($factory, $response, $request);
    }

    private function assertPrivateHeaders(Response $response): void
    {
        $cacheControl = $response->getHeader('Cache-Control')->getFieldValue();
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertSame('nosniff', $response->getHeader('X-Content-Type-Options')->getFieldValue());
        self::assertTrue($response->getMetadata('NotCacheable'));
    }
}
