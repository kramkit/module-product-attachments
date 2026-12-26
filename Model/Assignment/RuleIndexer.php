<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Assignment;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Lock\LockManagerInterface;

class RuleIndexer
{
    private const LOCK = 'kramkit_attachment_assignment_index';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleMatcher $matcher,
        private readonly LockManagerInterface $lock
    ) {
    }

    /** Rebuild the matches for one document. The caller holds the attachment row lock. */
    public function rebuild(int $attachmentId): void
    {
        $db = $this->resource->getConnection();
        $index = $this->resource->getTableName('kramkit_attachment_rule_index');
        $rules = $db->fetchAll($db->select()->from($this->resource->getTableName('kramkit_attachment_rule'))
            ->where('attachment_id = ?', $attachmentId)->order('rule_id ASC')->forUpdate(true));
        if (!$rules) {
            return;
        }
        $db->delete($index, ['rule_id IN (?)' => array_column($rules, 'rule_id')]);
        foreach ($rules as $rule) {
            $candidates = $this->matcher->candidates($rule)
                ->columns(['rule_id' => new Expression((string)(int)$rule['rule_id'])]);
            $db->query($db->insertFromSelect($candidates, $index, ['product_id', 'rule_id']));
        }
    }

    /** Keep each document's rebuilt index atomic and keep repeated cron jobs from overlapping. */
    public function run(?int $attachmentId = null): ?int
    {
        if (!$this->lock->lock(self::LOCK, 0)) {
            return null;
        }
        try {
            $db = $this->resource->getConnection();
            $attachments = $this->resource->getTableName('kramkit_attachment');
            $rules = $this->resource->getTableName('kramkit_attachment_rule');
            $after = 0;
            $count = 0;
            do {
                $select = $db->select()->from($rules, ['attachment_id'])->distinct(true)
                    ->where('attachment_id > ?', $after)->order('attachment_id ASC')->limit(100);
                if ($attachmentId !== null) {
                    $select->where('attachment_id = ?', $attachmentId);
                }
                $ids = $db->fetchCol($select);
                foreach ($ids as $id) {
                    $after = (int)$id;
                    $db->beginTransaction();
                    try {
                        $exists = $db->fetchOne($db->select()->from($attachments, ['attachment_id'])
                            ->where('attachment_id = ?', $after)->forUpdate(true));
                        if ($exists) {
                            $this->rebuild($after);
                            ++$count;
                        }
                        $db->commit();
                    } catch (\Throwable $error) {
                        if ($db->getTransactionLevel() > 0) {
                            $db->rollBack();
                        }
                        throw $error;
                    }
                }
            } while ($ids);
            return $count;
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }
}
