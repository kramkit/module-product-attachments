<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Adminhtml\Attachment;

use KramKit\ProductAttachments\Controller\Document\PrivateResponse;
use KramKit\ProductAttachments\Model\Review;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Decide extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_ProductAttachments::review';

    public function __construct(
        Action\Context $context,
        private readonly Session $authSession,
        private readonly Review $review,
        private readonly PrivateResponse $privateResponse,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        /** @var Http $request */
        $request = $this->getRequest();
        $post = $request->getPostValue();
        $redirect = $this->resultRedirectFactory->create();
        foreach (['attachment_id', 'revision_id', 'lock_version'] as $key) {
            if (!filter_var($post[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                $this->messageManager->addErrorMessage(__('Invalid review request.'));
                return $redirect->setPath('*/*/index');
            }
        }
        $id = (int)$post['attachment_id'];
        try {
            if (($post['decision'] ?? null) === 'inspect') {
                return $this->privateResponse->download($this->review->inspect(
                    $id,
                    (int)$post['revision_id'],
                    (int)$post['lock_version']
                ));
            }
            $state = $this->review->decide(
                $id,
                (int)$post['revision_id'],
                (int)$post['lock_version'],
                (int)$this->authSession->getUser()->getId(),
                is_string($post['decision'] ?? null) ? $post['decision'] : ''
            );
            if ($state === 'quarantined') {
                $this->messageManager->addErrorMessage(__('The scanner quarantined this file. Matching files are blocked.'));
            } else {
                $this->messageManager->addSuccessMessage(__('The revision review was recorded.'));
            }
        } catch (LocalizedException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        } catch (\Throwable $error) {
            $this->logger->error('Attachment review failed.', ['exception' => $error]);
            $this->messageManager->addErrorMessage(__('The review could not be saved.'));
        }
        return $redirect->setPath('*/*/edit', ['attachment_id' => $id]);
    }
}
