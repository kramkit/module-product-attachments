<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Order;

use KramKit\ProductAttachments\Controller\Document\PrivateResponse;
use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class Download implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Session $session,
        private readonly StoreManagerInterface $stores,
        private readonly OrderDocuments $documents,
        private readonly PrivateResponse $response
    ) {
    }

    public function execute(): Raw
    {
        try {
            $token = $this->request->getQueryValue('access');
            $customerId = null;
            if ($token === null && $this->session->isLoggedIn()) {
                $customerId = (int) $this->session->getCustomerId();
            }
            if ($token !== null && (!is_string($token) || !$this->request->isSecure())) {
                throw new NoSuchEntityException();
            }

            $download = $this->documents->download(
                $this->response->getId('order_id'),
                (int) $this->stores->getStore()->getId(),
                $this->response->getId('document_id'),
                $customerId,
                $token,
                !$this->request->isHead()
            );
            $result = $this->response->download($download);
        } catch (NoSuchEntityException) {
            $result = $this->response->notFound();
        }
        return $result->setHeader('Referrer-Policy', 'no-referrer', true)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
    }
}
