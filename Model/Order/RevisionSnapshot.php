<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Order;

use KramKit\ProductAttachments\Model\PurchaseDocuments;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Customer\Model\Group;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;

class RevisionSnapshot
{
    private \WeakMap $pending;

    public function __construct(
        private readonly PurchaseDocuments $documents,
        private readonly Entitlements $entitlements
    ) {
        $this->pending = new \WeakMap();
    }

    public function capture(Order $order): void
    {
        $storeId = (int) $order->getStoreId();
        $isGuest = (int) $order->getCustomerIsGuest() === 1;
        $group = $isGuest ? Group::NOT_LOGGED_IN_ID : $order->getCustomerGroupId();
        if ($order->getId() || $storeId <= 0 || $group === null || (!$isGuest && (int) $group <= 0)) {
            return;
        }

        $byProduct = [];
        foreach ((array) $order->getItems() as $item) {
            if (!$item instanceof Item || $item->getItemId() || (float) $item->getQtyOrdered() <= 0) {
                continue;
            }
            $productId = (int) $item->getProductId();
            if ($item->getParentItem()?->getProductType() === Configurable::TYPE_CODE) {
                continue;
            }
            if ($item->getProductType() === Configurable::TYPE_CODE) {
                $children = array_values((array) $item->getChildrenItems());
                if (count($children) === 1 && $children[0] instanceof Item) {
                    $this->pending[$item] = $this->documents->configurableRows(
                        $productId,
                        (int) $children[0]->getProductId(),
                        $storeId,
                        (int) $group
                    );
                }
                continue;
            }
            $byProduct[$productId] ??= $this->documents->snapshotRows($productId, $storeId, (int) $group);
            $this->pending[$item] = $byProduct[$productId];
        }
    }

    public function persist(Item $item): void
    {
        $rows = $this->pending[$item] ?? [];
        unset($this->pending[$item]);
        if ($rows && ($itemId = (int) $item->getItemId()) > 0) {
            // The order item and its snapshot are written through Magento's sales transaction.
            $this->entitlements->record($itemId, $rows);
        }
    }
}
