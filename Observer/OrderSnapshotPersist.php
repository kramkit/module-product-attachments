<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Observer;

use KramKit\ProductAttachments\Model\Order\RevisionSnapshot;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order\Item;

class OrderSnapshotPersist implements ObserverInterface
{
    public function __construct(private readonly RevisionSnapshot $snapshot)
    {
    }

    public function execute(Observer $observer): void
    {
        $item = $observer->getEvent()->getData('item');
        if ($item instanceof Item) {
            $this->snapshot->persist($item);
        }
    }
}
