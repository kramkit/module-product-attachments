<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Adminhtml\Product;

use KramKit\ProductAttachments\Model\Assignment\AssignmentEditor;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Assign extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_ProductAttachments::manage';

    public function __construct(
        Action\Context $context,
        private readonly AssignmentEditor $editor,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function execute(): ResultInterface
    {
        /** @var Http $request */
        $request = $this->getRequest();
        $productId = filter_var($request->getPost('product_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 4294967295],
        ]);
        $redirect = $this->resultRedirectFactory->create();
        if ($productId === false) {
            $this->messageManager->addErrorMessage(__('Select a valid product.'));
            return $redirect->setPath('catalog/product/index');
        }
        $storeId = (int)filter_var($request->getPost('store_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 65535],
        ]);
        $document = $request->getPost('document');
        $mode = $request->getPost('mode');
        $user = $this->_auth->getUser();
        $actor = $user instanceof \Magento\User\Model\User ? (int)$user->getId() : 0;
        try {
            if (!is_string($document) || !preg_match('/\A([1-9]\d{0,9}):([1-9]\d{0,9})\z/', $document, $parts)
                || (int)$parts[1] > 4294967295 || (int)$parts[2] > 4294967295
                || !in_array($mode, ['add', 'remove'], true) || $actor < 1
            ) {
                throw new LocalizedException(__('Choose an attachment and try again.'));
            }
            $changed = $this->editor->setExplicit((int)$parts[1], (int)$parts[2], $productId, $mode === 'add', $actor);
            if ($changed) {
                $message = $mode === 'add'
                    ? __('The document was linked to this product.')
                    : __('The explicit link was removed. Matching assignment rules still apply.');
                $this->messageManager->addSuccessMessage($message);
            } else {
                $this->messageManager->addNoticeMessage(__('This product link already has the requested assignment.'));
            }
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (\Throwable $error) {
            $this->logger->error('Product attachment picker could not save an assignment.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('The product link could not be saved. Reload the product and try again.'));
        }
        return $redirect->setPath('catalog/product/edit', ['id' => $productId, 'store' => $storeId]);
    }
}
