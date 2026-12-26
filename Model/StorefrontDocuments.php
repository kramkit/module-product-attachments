<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use KramKit\ProductAttachments\Model\Assignment\EffectiveAssignments;
use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use Magento\Catalog\Helper\Product as ProductHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Group;
use Magento\Customer\Model\Session;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class StorefrontDocuments
{
    private const PUBLIC_FIELDS = [
        'attachment_id', 'title', 'description', 'document_type', 'revision_number',
        'revision_id', 'file_name', 'file_size', 'mime_type', 'valid_until',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly Session $session,
        private readonly \Magento\Customer\Model\Config\Share $sharing,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CollectionFactory $products,
        private readonly ProductHelper $productHelper,
        private readonly DocumentAccess $access,
        private readonly ResourceConnection $resource,
        private readonly DocumentQuery $documents,
        private readonly PrivateStorage $storage,
        private readonly LoggerInterface $logger,
        private readonly Configurable $configurable,
        private readonly EffectiveAssignments $assignments
    ) {
    }

    public function forProduct(int $productId, int $variantId = 0): array
    {
        return $this->publicRows($this->eligible($productId, $variantId, false));
    }

    /** The API supplies only the authenticated customer ID. Browser session state is ignored. */
    public function forProducts(array $ids, ?int $customerId): array
    {
        if (!$ids || count($ids) > 100 || !$this->config->isEnabled()) {
            return [];
        }
        $visible = $this->visibleProducts(array_unique(array_map('intval', $ids)));
        if (!$visible) {
            return [];
        }
        $result = array_fill_keys($visible, []);
        $rows = $this->rows($visible, $this->groupId($customerId), false);
        foreach ($this->publicRows($rows) as $i => $row) {
            $result[(int)$rows[$i]['product_id']][] = $row;
        }
        return $result;
    }

    public function download(int $productId, int $attachmentId, int $revisionId, bool $count, int $variantId = 0): array
    {
        // Resolve the full selection first. A forged parent URL cannot bypass a selected variant.
        foreach ($this->eligible($productId, $variantId, true) as $row) {
            if ((int)$row['attachment_id'] !== $attachmentId || (int)$row['revision_id'] !== $revisionId) {
                continue;
            }
            try {
                $content = $this->storage->read($row);
            } catch (LocalizedException) {
                $this->logger->warning('Product attachment revision failed the storage check.', ['revision_id' => $revisionId]);
                throw new NoSuchEntityException();
            }
            if ($count) {
                $this->resource->getConnection()->update(
                    $this->resource->getTableName('kramkit_attachment_revision'),
                    ['download_count' => new Expression('download_count + 1')],
                    ['revision_id = ?' => $revisionId]
                );
            }
            return ['content' => $content, 'file_name' => $row['file_name'], 'mime_type' => $row['mime_type']];
        }
        throw new NoSuchEntityException();
    }

    private function publicRows(array $rows): array
    {
        $keys = array_flip(self::PUBLIC_FIELDS);
        return array_map(static fn(array $row): array => array_intersect_key($row, $keys), $rows);
    }

    private function groupId(?int $customerId): int
    {
        if ($customerId === null) {
            return Group::NOT_LOGGED_IN_ID;
        }
        $customer = $this->customers->getById($customerId);
        if ($this->sharing->isWebsiteScope()
            && (int)$customer->getWebsiteId() !== (int)$this->storeManager->getStore()->getWebsiteId()
        ) {
            throw new NoSuchEntityException();
        }
        $groupId = (int)$customer->getGroupId();
        if ($groupId <= 0) {
            throw new NoSuchEntityException();
        }
        return $groupId;
    }

    private function visibleProducts(array $ids, int $variantId = 0): array
    {
        $store = $this->storeManager->getStore();
        $products = $this->products->create()->setStoreId((int)$store->getId())
            ->addStoreFilter($store)->addIdFilter($ids)->addAttributeToSelect(['status', 'visibility']);
        $visible = [];
        foreach ($products as $product) {
            $id = (int)$product->getId();
            // Configurable children are frequently not individually visible. The parent is checked separately.
            if ((int)$product->getStatus() === Status::STATUS_ENABLED
                && ($id === $variantId || $this->productHelper->canShow($product))
            ) {
                $visible[] = $id;
            }
        }
        return $visible;
    }

    private function rows(array $ids, int $groupId, bool $withStorage): array
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        $query = $this->documents->assigned($ids, $storeId, 'catalog');
        if ($withStorage) {
            $query->columns(['storage_key'], 'r');
        }
        return $this->access->select($this->resource->getConnection()->fetchAll($query), $storeId, $groupId);
    }

    private function eligible(int $productId, int $variantId, bool $withStorage): array
    {
        if ($productId < 1 || $variantId < 0 || $productId === $variantId || !$this->config->isEnabled()) {
            throw new NoSuchEntityException();
        }
        $ids = $variantId ? [$productId, $variantId] : [$productId];
        if (array_diff($ids, $this->visibleProducts($ids, $variantId))) {
            throw new NoSuchEntityException();
        }
        if ($variantId && !in_array($productId, array_map('intval', $this->configurable->getParentIdsByChild($variantId)), true)) {
            throw new NoSuchEntityException();
        }
        $customerId = $this->session->isLoggedIn() ? (int)$this->session->getCustomerId() : null;
        $rows = $this->rows($ids, $this->groupId($customerId), $withStorage);
        if (!$variantId) {
            return $rows;
        }
        $variants = array_filter($rows, static fn(array $row): bool => (int)$row['product_id'] === $variantId);
        if ($variants) {
            return array_values($variants);
        }
        $excluded = $this->resource->getConnection()->fetchAll($this->assignments->exclusions([$variantId]));
        $deny = array_flip(array_column($excluded, 'attachment_id'));
        return array_values(array_filter($rows, static fn(array $row): bool => !isset($deny[$row['attachment_id']])));
    }
}
