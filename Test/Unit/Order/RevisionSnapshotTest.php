<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Order;

use KramKit\ProductAttachments\Model\Order\Entitlements;
use KramKit\ProductAttachments\Model\Order\RevisionSnapshot;
use KramKit\ProductAttachments\Model\PurchaseDocuments;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use PHPUnit\Framework\TestCase;

class RevisionSnapshotTest extends TestCase
{
    public function testReorderCapturesItsOwnRevisionsAndOrderUpdatesKeepPurchasedRevisions(): void
    {
        $documents = $this->createMock(PurchaseDocuments::class);
        $original = [['attachment_id' => 5, 'revision_id' => 10, 'title' => 'Manuel d’été']];
        $new = [['attachment_id' => 5, 'revision_id' => 11, 'title' => 'Manuel d’été']];
        $documents->expects(self::exactly(2))->method('snapshotRows')->with(12, 3, 0)
            ->willReturnOnConsecutiveCalls($original, $new);
        $expected = [20 => $original, 21 => $new];
        $entitlements = $this->createMock(Entitlements::class);
        $entitlements->expects(self::exactly(2))->method('record')
            ->willReturnCallback(static function (int $itemId, array $rows) use ($expected): void {
                self::assertSame($expected[$itemId], $rows);
            });
        $snapshot = new RevisionSnapshot($documents, $entitlements);
        foreach ([20, 21] as $id) {
            $item = $this->createConfiguredStub(Item::class, ['getProductId' => 12, 'getQtyOrdered' => 1]);
            $item->method('getItemId')->willReturnOnConsecutiveCalls(null, $id);
            $order = $this->createConfiguredStub(Order::class, [
                'getStoreId' => 3,
                'getCustomerIsGuest' => 1,
                'getItems' => [$item],
            ]);
            $order->method('getId')->willReturnOnConsecutiveCalls(null, 101);
            $snapshot->capture($order);
            $snapshot->persist($item);
            $snapshot->capture($order);
            $snapshot->persist($item);
        }
    }

    public function testConfigurableSnapshotsRespectEachSelectedChildOnItsPaidParent(): void
    {
        $documents = $this->createMock(PurchaseDocuments::class);
        $documents->expects(self::never())->method('snapshotRows');
        $rows = [['attachment_id' => 42, 'revision_id' => 50, 'title' => 'Guide']];
        $documents->expects(self::exactly(2))->method('configurableRows')
            ->willReturnCallback(static function (int $parent, int $child, int $store, int $group) use ($rows): array {
                self::assertSame([17, 3, 0], [$parent, $store, $group]);
                return $child === 13 ? [] : $rows;
            });
        $entitlements = $this->createMock(Entitlements::class);
        $entitlements->expects(self::once())->method('record')->with(114, $rows);
        $snapshot = new RevisionSnapshot($documents, $entitlements);
        $items = [];
        foreach ([13, 14] as $id) {
            $child = $this->createConfiguredStub(Item::class, ['getProductId' => $id, 'getQtyOrdered' => 1]);
            $child->method('getItemId')->willReturnOnConsecutiveCalls(null, $id);
            $parent = $this->createConfiguredStub(Item::class, [
                'getProductId' => 17, 'getQtyOrdered' => 1, 'getProductType' => 'configurable',
                'getChildrenItems' => [$child],
            ]);
            $child->method('getParentItem')->willReturn($parent);
            $parent->method('getItemId')->willReturnOnConsecutiveCalls(null, $id + 100);
            $items[] = $parent;
            $items[] = $child;
        }
        $snapshot->capture($this->createConfiguredStub(Order::class, [
            'getStoreId' => 3, 'getCustomerIsGuest' => 1, 'getItems' => $items,
        ]));
        foreach ($items as $item) {
            $snapshot->persist($item);
        }
    }
}
