<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Order;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;

class Entitlements
{
    private const TABLE = 'kramkit_attachment_order_item';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function record(int $orderItemId, array $documents): void
    {
        $rows = [];
        foreach ($documents as $row) {
            $rows[] = [
                'order_item_id' => $orderItemId,
                'attachment_id' => (int) $row['attachment_id'],
                'revision_id' => (int) $row['revision_id'],
                'title' => $row['title'],
            ];
        }
        $this->resource->getConnection('sales')->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            $rows,
            ['order_item_id']
        );
    }

    public function eligible(int $orderId, int $storeId, ?int $entitlementId = null): array
    {
        $db = $this->resource->getConnection('sales');
        $paidLines = $db->select()
            ->from(['ii' => $this->resource->getTableName('sales_invoice_item')], [
                'order_item_id', 'quantity' => new Expression('SUM(ii.qty)'),
            ])
            ->joinInner(['iv' => $this->resource->getTableName('sales_invoice')], 'iv.entity_id = ii.parent_id', [])
            ->where('iv.order_id = ?', $orderId)
            ->where('iv.store_id = ?', $storeId)
            ->where('iv.state = ?', Invoice::STATE_PAID)
            ->where('ii.qty > 0')
            ->group('ii.order_item_id');

        $query = $db->select()
            ->from(['i' => $this->resource->getTableName('sales_order_item')], [])
            ->joinInner(['e' => $this->resource->getTableName(self::TABLE)], 'e.order_item_id = i.item_id', [
                'entitlement_id', 'attachment_id', 'revision_id', 'title',
            ])
            ->joinInner(['o' => $this->resource->getTableName('sales_order')], 'o.entity_id = i.order_id', [
                'customer_id', 'customer_is_guest', 'customer_email',
            ])
            ->joinInner(['paid' => $paidLines], 'paid.order_item_id = i.item_id', [])
            ->where('i.order_id = ?', $orderId)
            ->where('o.store_id = ?', $storeId)
            ->where('o.state IN (?)', [Order::STATE_PROCESSING, Order::STATE_COMPLETE])
            ->where('(o.base_total_paid > COALESCE(o.base_total_refunded, 0) OR '
                . '(o.base_grand_total = 0 AND COALESCE(o.base_total_refunded, 0) = 0))')
            ->where('LEAST(paid.quantity, i.qty_ordered - COALESCE(i.qty_canceled, 0)) > COALESCE(i.qty_refunded, 0)')
            ->order('e.entitlement_id ASC');
        if ($entitlementId !== null) {
            $query->where('e.entitlement_id = ?', $entitlementId);
        }
        return $db->fetchAll($query);
    }

    public function countDownload(int $revisionId): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName('kramkit_attachment_revision'),
            ['download_count' => new Expression('download_count + 1')],
            ['revision_id = ?' => $revisionId]
        );
    }
}
