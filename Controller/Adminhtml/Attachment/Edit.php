<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Adminhtml\Attachment;

use KramKit\ProductAttachments\Model\Library;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_ProductAttachments::view';

    /**
     * Set up the attachment details action and its admin draft storage.
     *
     * @param Action\Context $context
     * @param PageFactory $pageFactory
     * @param Library $library
     * @param DataPersistorInterface $dataPersistor
     * @param LoggerInterface $logger
     */
    public function __construct(
        Action\Context $context,
        private readonly PageFactory $pageFactory,
        private readonly Library $library,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly \KramKit\ProductAttachments\Model\AccessPreview $preview,
        private readonly \KramKit\ProductAttachments\Model\ChangeLog $changes,
        private readonly \KramKit\ProductAttachments\Model\Storage\Scanner $scanner,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Open an attachment and its history or display the new attachment form.
     */
    public function execute(): ResultInterface
    {
        $requestedId = $this->getRequest()->getParam('attachment_id');
        $id = $requestedId === null ? 0 : filter_var(
            $requestedId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($id === false) {
            $this->messageManager->addErrorMessage(__('The attachment ID is invalid.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }
        $canManage = $this->_authorization->isAllowed(Save::ADMIN_RESOURCE);
        if ($id === 0 && !$canManage) {
            $this->messageManager->addErrorMessage(__('You do not have permission to create an attachment.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $persistorKey = 'kramkit_product_attachment_' . $id;
        $attachment = [];
        $history = [];
        try {
            if ($id > 0) {
                $attachment = $this->library->get($id);
                $history = $this->library->history($id);
            }
        } catch (NoSuchEntityException) {
            $this->dataPersistor->clear($persistorKey);
            $this->messageManager->addErrorMessage(__('This attachment no longer exists.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        } catch (\Throwable $exception) {
            $this->logger->error('The product attachment could not be loaded.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('The attachment could not be loaded. Try again.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $draft = $this->dataPersistor->get($persistorKey);
        $this->dataPersistor->clear($persistorKey);

        /** @var \Magento\Backend\Model\View\Result\Page $page */
        $page = $this->pageFactory->create();
        $page->setActiveMenu('KramKit_ProductAttachments::attachments');
        $page->getConfig()->getTitle()->prepend($id === 0 ? __('New Attachment') : __('Attachment Details'));
        $workspace = $page->getLayout()->getBlock('kramkit.attachments.edit');
        if (!$workspace instanceof \KramKit\ProductAttachments\Block\Adminhtml\Workspace) {
            throw new \Magento\Framework\Exception\LocalizedException(__('The attachment layout is unavailable.'));
        }
        $storeId = (int)$this->getRequest()->getParam('preview_store', 0);
        $groupId = (int)$this->getRequest()->getParam('preview_group', 0);
        $workspace->addData([
            'preview_store' => $storeId,
            'preview_group' => $groupId,
            'preview' => $id ? $this->preview->preview($id, $storeId, $groupId) : [],
            'changes' => $id ? $this->changes->recent($id) : [],
            'scanner' => $this->scanner->required(),
            'attachment' => $attachment,
            'history' => $history,
            'draft' => $canManage && is_array($draft) ? $draft : [],
        ]);
        return $page;
    }
}
