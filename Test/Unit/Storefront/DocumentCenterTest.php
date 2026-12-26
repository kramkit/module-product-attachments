<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storefront;

use KramKit\ProductAttachments\Controller\Document\Center;
use KramKit\ProductAttachments\Controller\Document\Fragment;
use KramKit\ProductAttachments\Controller\Document\PrivateResponse;
use KramKit\ProductAttachments\Model\Config;
use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class DocumentCenterTest extends TestCase
{
    public function testFullUnicodeSkuLoadsTheStoreScopedPolicy(): void
    {
        $products = $this->createMock(ProductRepositoryInterface::class);
        $product = $this->createStub(ProductInterface::class);
        $product->method('getId')->willReturn(17);
        $product->method('getSku')->willReturn('Pâte-17');
        $products->expects($this->once())->method('get')->with('Pâte-17', false, 2)->willReturn($product);
        $rows = [['title' => 'Données techniques']];
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProduct')->with(17)->willReturn($rows);
        $fragment = $this->createMock(Fragment::class);
        $response = new Raw();
        $fragment->expects($this->once())->method('render')->with(17, 0, $rows)->willReturn($response);

        self::assertSame($response, $this->center('Pâte-17', $products, $documents, $fragment)->execute());
    }

    public function testUnavailableProductProducesAnEmptyFragment(): void
    {
        $products = $this->createMock(ProductRepositoryInterface::class);
        $product = $this->createStub(ProductInterface::class);
        $product->method('getId')->willReturn(17);
        $product->method('getSku')->willReturn('SKU-17');
        $products->expects($this->once())->method('get')->with('SKU-17', false, 2)->willReturn($product);
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProduct')->with(17)
            ->willThrowException(new NoSuchEntityException());
        $fragment = $this->createMock(Fragment::class);
        $response = new Raw();
        $fragment->expects($this->once())->method('render')->with(17, 0, [])->willReturn($response);

        self::assertSame($response, $this->center('SKU-17', $products, $documents, $fragment)->execute());
    }

    public function testMalformedSkuDoesNotQueryTheCatalog(): void
    {
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects($this->never())->method('get');
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->never())->method('forProduct');
        $fragment = $this->createMock(Fragment::class);
        $response = new Raw();
        $fragment->expects($this->once())->method('render')->with(0, 0, [])->willReturn($response);

        self::assertSame($response, $this->center(['SKU-17'], $products, $documents, $fragment)->execute());
    }

    private function center(
        mixed $sku,
        ProductRepositoryInterface $products,
        StorefrontDocuments $documents,
        Fragment $fragment
    ): Center {
        $request = $this->createStub(Http::class);
        $request->method('getQueryValue')->willReturnMap([['sku', null, $sku], ['fragment', null, '1']]);
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        return new Center(
            $request,
            $config,
            $stores,
            $products,
            $documents,
            $this->createStub(PrivateResponse::class),
            $fragment,
            $this->createStub(PageFactory::class)
        );
    }
}
