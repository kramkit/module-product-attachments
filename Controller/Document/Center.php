<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Document;

use KramKit\ProductAttachments\Block\Product\DocumentCenter;
use KramKit\ProductAttachments\Block\Product\DocumentList;
use KramKit\ProductAttachments\Model\Config;
use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

class Center implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Config $config,
        private readonly StoreManagerInterface $stores,
        private readonly ProductRepositoryInterface $products,
        private readonly StorefrontDocuments $documents,
        private readonly PrivateResponse $response,
        private readonly Fragment $fragment,
        private readonly PageFactory $pages
    ) {
    }

    public function execute(): ResultInterface
    {
        if (!$this->config->isEnabled()) {
            return $this->response->notFound();
        }

        $input = $this->request->getQueryValue('sku');
        $sku = $this->normalizeSku($input);
        $productId = 0;
        $documents = [];
        if ($sku !== '') {
            try {
                $storeId = (int) $this->stores->getStore()->getId();
                $product = $this->products->get($sku, false, $storeId);
                if ($product->getSku() === $sku) {
                    $productId = (int) $product->getId();
                    $documents = $this->documents->forProduct($productId);
                }
            } catch (NoSuchEntityException) {
                // An unavailable product and an empty authorized result share the same response.
            }
        }

        if ($this->request->getQueryValue('fragment') === '1') {
            return $this->fragment->render($productId, 0, $documents);
        }

        $page = $this->pages->create();
        $page->getConfig()->getTitle()->set(__('Document center'));
        $center = $page->getLayout()->getBlock('kramkit.product.attachments.center');
        if (!$center instanceof DocumentCenter) {
            return $this->response->notFound();
        }

        $center->setData('sku', $sku);
        $center->setData('searched', $input !== null);
        $center->setData('has_documents', $documents !== []);
        $list = $center->getChildBlock('documents');
        if ($list instanceof DocumentList) {
            $list->setData('product_id', $productId);
            $list->setData('documents', $documents);
        }

        $this->response->applyHeaders($page);
        $page->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        return $page;
    }

    private function normalizeSku(mixed $input): string
    {
        if (!is_string($input) || strlen($input) > 256 || !mb_check_encoding($input, 'UTF-8')) {
            return '';
        }
        $sku = trim($input);
        return mb_strlen($sku, 'UTF-8') <= 64 && !preg_match('/[\x00-\x1F\x7F]/', $sku) ? $sku : '';
    }
}
