<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Document;

use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Exception\NoSuchEntityException;

class Download implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly StorefrontDocuments $documents,
        private readonly PrivateResponse $privateResponse
    ) {
    }

    public function execute(): Raw
    {
        try {
            $download = $this->documents->download(
                $this->privateResponse->getId('product_id'),
                $this->privateResponse->getId('attachment_id'),
                $this->privateResponse->getId('revision_id'),
                !$this->request->isHead(),
                $this->privateResponse->getId('variant_id', true)
            );
        } catch (NoSuchEntityException) {
            return $this->privateResponse->notFound();
        }

        return $this->privateResponse->download($download);
    }
}
