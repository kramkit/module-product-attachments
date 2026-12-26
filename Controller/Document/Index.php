<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Document;

use KramKit\ProductAttachments\Block\Product\DocumentList;
use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly StorefrontDocuments $documents,
        private readonly PrivateResponse $privateResponse,
        private readonly Fragment $fragment,
        private readonly PageFactory $pageFactory
    ) {
    }

    public function execute(): ResultInterface
    {
        try {
            $productId = $this->privateResponse->getId('product_id');
            $variantId = $this->privateResponse->getId('variant_id', true);
            $documents = $this->documents->forProduct($productId, $variantId);
        } catch (NoSuchEntityException) {
            return $this->privateResponse->notFound();
        }

        if ($this->request->getQueryValue('fragment') === '1') {
            return $this->fragment->render($productId, $variantId, $documents);
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Product documents'));
        $list = $page->getLayout()->getBlock('kramkit.product.attachments.list');
        if (!$list instanceof DocumentList) {
            return $this->privateResponse->notFound();
        }

        $list->setData('product_id', $productId);
        $list->setData('variant_id', $variantId);
        $list->setData('documents', $documents);
        $this->privateResponse->applyHeaders($page);
        $page->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        return $page;
    }
}
