<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Adminhtml\Attachment;

use KramKit\ProductAttachments\Model\Library;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_ProductAttachments::view';
    private const PAGE_SIZE = 25;

    /**
     * Set up the library listing action.
     *
     * @param Action\Context $context
     * @param PageFactory $pageFactory
     * @param Library $library
     * @param LoggerInterface $logger
     */
    public function __construct(
        Action\Context $context,
        private readonly PageFactory $pageFactory,
        private readonly Library $library,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Render the requested page of matching attachments.
     */
    public function execute(): Page
    {
        $query = $this->getRequest()->getParam('q', '');
        $query = is_string($query) ? trim(mb_substr($query, 0, 255)) : '';
        $current = $this->getRequest()->getParam('p', 1);
        $current = filter_var(
            $current,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, self::PAGE_SIZE)]]
        ) ?: 1;

        $data = [
            'query' => $query,
            'p' => $current,
            'page_size' => self::PAGE_SIZE,
            'items' => [],
            'total' => 0,
            'unavailable' => false,
        ];
        try {
            $result = $this->library->search($query, $current, self::PAGE_SIZE);
            $last = max(1, (int) ceil($result['total'] / self::PAGE_SIZE));
            if ($current > $last) {
                $data['p'] = $last;
                $result = $this->library->search($query, $last, self::PAGE_SIZE);
            }
            $data['items'] = $result['items'];
            $data['total'] = $result['total'];
        } catch (\Throwable $exception) {
            $this->logger->error('Product attachments could not be listed.', ['exception' => $exception]);
            $data['unavailable'] = true;
            $this->messageManager->addErrorMessage(__('The attachment library could not be loaded. Try again.'));
        }

        /** @var \Magento\Backend\Model\View\Result\Page $page */
        $page = $this->pageFactory->create();
        $page->setActiveMenu('KramKit_ProductAttachments::attachments');
        $page->getConfig()->getTitle()->prepend(__('Product Attachments'));
        $workspace = $page->getLayout()->getBlock('kramkit.attachments.index');
        if (!$workspace instanceof \KramKit\ProductAttachments\Block\Adminhtml\Workspace) {
            throw new \Magento\Framework\Exception\LocalizedException(__('The attachment layout is unavailable.'));
        }
        $workspace->addData($data);
        return $page;
    }
}
