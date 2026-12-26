<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Adminhtml\Attachment;

use KramKit\ProductAttachments\Model\Library;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Restore extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_ProductAttachments::manage';

    /**
     * Set up the revision restore action.
     *
     * @param Action\Context $context
     * @param Library $library
     * @param LoggerInterface $logger
     */
    public function __construct(
        Action\Context $context,
        private readonly Library $library,
        private readonly \Magento\Backend\Model\Auth\Session $authSession,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Restore the selected revision and return to the attachment.
     */
    public function execute(): ResultInterface
    {
        /** @var \Magento\Framework\App\Request\Http $request */
        $request = $this->getRequest();
        $post = $request->getPostValue();
        $id = filter_var($post['attachment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $revision = filter_var($post['revision_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $version = filter_var($post['lock_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $redirect = $this->resultRedirectFactory->create();
        if ($id === false || $revision === false || $version === false) {
            $this->messageManager->addErrorMessage(__('The attachment revision request was invalid.'));
            return $redirect->setPath('*/*/index');
        }
        try {
            $this->library->restore($id, $revision, $version, (int)$this->authSession->getUser()->getId());
            $this->messageManager->addSuccessMessage(__('The previous file was submitted as a new revision for approval.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('The product attachment revision could not be restored.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('The revision could not be restored. Try again.'));
        }
        return $redirect->setPath('*/*/edit', ['attachment_id' => $id]);
    }
}
