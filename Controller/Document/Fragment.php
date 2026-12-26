<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Document;

use KramKit\ProductAttachments\Block\Product\DocumentList;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\View\Element\BlockFactory;

class Fragment
{
    private const CONTENT_TYPE = 'text/html; charset=UTF-8';

    public function __construct(
        private readonly BlockFactory $blockFactory,
        private readonly PrivateResponse $response
    ) {
    }

    public function render(int $productId, int $variantId, array $documents): Raw
    {
        if (!$documents) {
            return $this->response->raw('', self::CONTENT_TYPE)->setHttpResponseCode(204);
        }

        $list = $this->blockFactory->createBlock(DocumentList::class);
        $list->setNameInLayout('kramkit.product.attachments.fragment');
        $list->setData('product_id', $productId);
        $list->setData('variant_id', $variantId);
        $list->setData('documents', $documents);
        $list->setTemplate('KramKit_ProductAttachments::product/documents.phtml');
        return $this->response->raw($list->toHtml(), self::CONTENT_TYPE);
    }
}
