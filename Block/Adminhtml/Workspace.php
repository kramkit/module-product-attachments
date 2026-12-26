<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory;
use Magento\Framework\Phrase;
use Magento\Store\Model\System\StoreFactory;

class Workspace extends Template
{
    public const ROUTE = 'kramkit_attachments/attachment/';

    /**
     * Set up the page block with the Magento scope providers.
     *
     * @param Template\Context $context
     * @param StoreFactory $storeFactory
     * @param CollectionFactory $groupCollectionFactory
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        private readonly StoreFactory $storeFactory,
        private readonly CollectionFactory $groupCollectionFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Check whether to show the editing controls.
     */
    public function canManage(): bool
    {
        return $this->_authorization->isAllowed('KramKit_ProductAttachments::manage');
    }

    public function renderPreview(): string
    {
        return $this->fetchView($this->getTemplateFile('KramKit_ProductAttachments::preview.phtml'));
    }

    public function canReview(): bool
    {
        return $this->_authorization->isAllowed('KramKit_ProductAttachments::review');
    }

    /**
     * Preserve the search term when navigating the result pages.
     *
     * @param int $page
     */
    public function getIndexUrl(int $page = 1): string
    {
        $query = [];
        if ((string) $this->getData('query') !== '') {
            $query['q'] = $this->getData('query');
        }
        if ($page > 1) {
            $query['p'] = $page;
        }
        return $this->getUrl(self::ROUTE . 'index', ['_query' => $query]);
    }

    /**
     * Build the details link; omitting the attachment ID opens the new attachment form.
     *
     * @param int $id
     */
    public function getEditUrl(int $id = 0): string
    {
        return $this->getUrl(self::ROUTE . 'edit', $id > 0 ? ['attachment_id' => $id] : []);
    }

    /**
     * Return the document type labels used in the editor and list.
     *
     * @return array<string, Phrase>
     */
    public function getDocumentTypes(): array
    {
        return [
            'manual' => __('Manual'),
            'specification' => __('Specification'),
            'certificate' => __('Certificate'),
            'warranty' => __('Warranty'),
            'other' => __('Other'),
        ];
    }

    /**
     * Describe the status as of the current UTC date.
     *
     * @param array $row
     */
    public function getStatusLabel(array $row): Phrase
    {
        if (empty($row['is_active'])) {
            return __('Inactive');
        }
        $today = gmdate('Y-m-d');
        if (!empty($row['valid_from']) && $row['valid_from'] > $today) {
            return __('Scheduled');
        }
        if (!empty($row['valid_until']) && $row['valid_until'] < $today) {
            return __('Expired');
        }
        return __('Active');
    }

    /**
     * Overlay the user's failed submission while retaining its original lock version.
     */
    public function getFields(): array
    {
        $fields = array_replace([
            'attachment_id' => 0,
            'lock_version' => 0,
            'access_mode' => 'catalog',
            'require_translation' => 0,
            'title' => '',
            'description' => '',
            'document_type' => '',
            'is_active' => 0,
            'sort_order' => 0,
            'valid_from' => '',
            'valid_until' => '',
            'skus' => '',
            'store_ids' => [],
            'group_ids' => [],
        ], $this->getData('attachment'), $this->getData('draft'));
        foreach (['file_store_id' => 0, 'local_title' => '', 'local_description' => ''] as $key => $default) {
            $fields[$key] = $this->getData('draft')[$key] ?? $default;
        }
        if (is_array($fields['skus'])) {
            $fields['skus'] = implode("\n", $fields['skus']);
        }
        $fields['store_ids'] = array_map('intval', $fields['store_ids']);
        $fields['group_ids'] = array_map('intval', $fields['group_ids']);
        return $fields;
    }

    /**
     * Include removed store views so their selection can be reviewed and explicitly cleared.
     *
     * @param list<int> $selected
     * @return array<int, string|Phrase>
     */
    public function getStoreOptions(array $selected): array
    {
        $store = $this->storeFactory->create();
        $options = [];
        foreach ($store->getStoreCollection() as $view) {
            $id = (int) $view->getId();
            if ($id > 0) {
                $options[$id] = $store->getStoreNameWithWebsite($id);
            }
        }
        foreach (array_diff($selected, array_keys($options)) as $id) {
            $options[$id] = __('Unavailable store view (ID %1)', $id);
        }
        return $options;
    }

    /**
     * Include the guest group and preserve selected IDs for removed customer groups.
     *
     * @param list<int> $selected
     * @return array<int, string|Phrase>
     */
    public function getCustomerGroupOptions(array $selected): array
    {
        $options = $this->groupCollectionFactory->create()->toOptionHash();
        $options[0] = __('Guests (Not Logged In)');
        foreach (array_diff($selected, array_keys($options)) as $id) {
            $options[$id] = __('Unavailable customer group (ID %1)', $id);
        }
        return $options;
    }
}
