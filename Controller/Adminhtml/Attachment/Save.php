<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Adminhtml\Attachment;

use KramKit\ProductAttachments\Model\Library;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_ProductAttachments::manage';

    private const EDITABLE_FIELDS = [
        'title',
        'description',
        'document_type',
        'is_active',
        'sort_order',
        'valid_from',
        'valid_until',
        'skus', 'access_mode', 'require_translation', 'file_store_id', 'local_title', 'local_description',
    ];

    /**
     * Set up the save action and its admin draft storage.
     *
     * @param Action\Context $context
     * @param Library $library
     * @param DataPersistorInterface $dataPersistor
     * @param LoggerInterface $logger
     */
    public function __construct(
        Action\Context $context,
        private readonly Library $library,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly \Magento\Backend\Model\Auth\Session $authSession,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Save the submitted attachment and optional upload.
     */
    public function execute(): ResultInterface
    {
        /** @var \Magento\Framework\App\Request\Http $request */
        $request = $this->getRequest();
        $post = $request->getPostValue();
        $id = filter_var($post['attachment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $version = filter_var($post['lock_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $redirect = $this->resultRedirectFactory->create();
        $editParams = $id > 0 ? ['attachment_id' => $id] : [];
        if ($id === false || $version === false || ($post['form_complete'] ?? '') !== '1') {
            $this->messageManager->addErrorMessage(__('The attachment form was incomplete. Reload it and try again.'));
            return $id === false ? $redirect->setPath('*/*/index') : $redirect->setPath('*/*/edit', $editParams);
        }

        $persistorKey = 'kramkit_product_attachment_' . $id;
        $data = ['attachment_id' => $id, 'lock_version' => $version];
        try {
            foreach (self::EDITABLE_FIELDS as $field) {
                if (!is_string($post[$field] ?? null)) {
                    throw new LocalizedException(__('An attachment field was submitted in an invalid format.'));
                }
                $data[$field] = $post[$field];
            }
            $data['store_ids'] = $this->readScopeIds($post['store_ids'] ?? [], 1);
            $data['group_ids'] = $this->readScopeIds($post['group_ids'] ?? [], 0);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $redirect->setPath('*/*/edit', $editParams);
        }

        $upload = $request->getFiles('attachment_file');
        try {
            if ($upload !== null && !is_array($upload)) {
                throw new LocalizedException(__('Select a valid attachment file and try again.'));
            }
            if (($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
                $upload = null;
            }
            $savedId = $this->library->save($data, $upload, (int)$this->authSession->getUser()->getId());
            $this->dataPersistor->clear($persistorKey);
            $this->messageManager->addSuccessMessage($upload
                ? __('The file is pending review. Approve it in Revision History before publication.')
                : __('The attachment was saved.'));
            return $redirect->setPath('*/*/edit', ['attachment_id' => $savedId]);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('The product attachment could not be saved.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('The attachment could not be saved. Try again.'));
        }
        $this->dataPersistor->set($persistorKey, $data);
        if ($upload !== null) {
            $this->messageManager->addNoticeMessage(__('Select the upload again before saving.'));
        }
        return $redirect->setPath('*/*/edit', $editParams);
    }

    /**
     * Read the checkbox values as numeric IDs; an empty list means unrestricted access.
     *
     * @param mixed $values
     * @param int $minimum
     * @return list<int>
     */
    private function readScopeIds(mixed $values, int $minimum): array
    {
        if (!is_array($values) || !array_is_list($values)) {
            throw new LocalizedException(__('The selected scopes were submitted in an invalid format.'));
        }
        $ids = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
            if ($id === false) {
                throw new LocalizedException(__('A selected scope is invalid.'));
            }
            $ids[] = $id;
        }
        return $ids;
    }
}
