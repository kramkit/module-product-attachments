<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Order;

use KramKit\ProductAttachments\Block\Order\Documents;
use KramKit\ProductAttachments\Controller\Document\PrivateResponse;
use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\BlockFactory;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly StoreManagerInterface $stores,
        private readonly OrderDocuments $documents,
        private readonly BlockFactory $blocks,
        private readonly PrivateResponse $response
    ) {
    }

    public function execute(): Raw
    {
        try {
            $token = $this->request->getQueryValue('access');
            if (!is_string($token) || !$this->request->isSecure()) {
                throw new NoSuchEntityException();
            }
            $orderId = $this->response->getId('order_id');
            $store = $this->stores->getStore();
            $documents = $this->documents->forGuest($orderId, (int) $store->getId(), $token);
            if (!$documents) {
                throw new NoSuchEntityException();
            }

            $html = $this->blocks->createBlock(Documents::class)
                ->setNameInLayout('kramkit.order.documents.guest')
                ->setData('authorized_documents', $documents)
                ->setData('order_id', $orderId)
                ->setData('guest_token', $token)
                ->setTemplate('KramKit_ProductAttachments::order/documents.phtml')
                ->toHtml();
            $result = $this->response->raw($html, 'text/html; charset=UTF-8')
                ->setHeader('Content-Security-Policy', "default-src 'none'; base-uri 'none'; frame-ancestors 'none'", true);
        } catch (NoSuchEntityException) {
            $result = $this->response->notFound();
        }
        return $result->setHeader('Referrer-Policy', 'no-referrer', true)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
    }
}
