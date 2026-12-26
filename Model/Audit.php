<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use KramKit\ProductAttachments\Model\Assignment\EffectiveAssignments;
use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use KramKit\ProductAttachments\Model\Storage\Scanner;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\LocalizedException;

/** Read-only, keyset-paginated inspection of active document records. */
class Audit
{
    public const MAX_DAYS = 3650;
    private const BATCH_SIZE = 200;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly PrivateStorage $storage,
        private readonly EffectiveAssignments $assignments,
        private readonly Scanner $scanner
    ) {
    }

    /** @return iterable<array{attachment_id: int, title: string, revision_number: ?int, sku_count: int, reasons: string[], expiry: ?string, file_issues: array}> */
    public function findings(DateTimeImmutable $today, int $days, bool $verifyFiles): iterable
    {
        if ($days < 0 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('The audit window is out of range.');
        }
        $today = $today->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        $firstDay = $today->format('Y-m-d');
        $lastDay = $today->modify('+' . $days . ' days')->format('Y-m-d');
        $connection = $this->resource->getConnection();
        $documents = $this->resource->getTableName('kramkit_attachment');
        $revisions = $this->resource->getTableName('kramkit_attachment_revision');
        $scanRequired = $this->scanner->required();
        $lastId = 0;

        do {
            $select = $connection->select()
                ->from(['a' => $documents], ['attachment_id', 'title', 'valid_until', 'require_translation'])
                ->where('a.is_active = ?', 1)
                ->where('a.attachment_id > ?', $lastId)
                ->order('a.attachment_id ASC')
                ->limit(self::BATCH_SIZE);
            $rows = $connection->fetchAll($select);
            if (!$rows) {
                break;
            }
            $ids = array_map('intval', array_column($rows, 'attachment_id'));
            $counts = $connection->select()
                ->from(['p' => $this->assignments->links(null, $ids)], ['attachment_id', 'sku_count' => new Expression('COUNT(*)')])
                ->group('p.attachment_id');
            $skuCounts = [];
            foreach ($connection->fetchAll($counts) as $count) {
                $skuCounts[(int)$count['attachment_id']] = (int)$count['sku_count'];
            }
            $files = $this->currentFiles($connection, $revisions, $ids, $verifyFiles, $scanRequired);
            foreach ($rows as $row) {
                $id = (int)$row['attachment_id'];
                $lastId = $id;
                $expiry = $row['valid_until'] === null ? null : (string)$row['valid_until'];
                $skuCount = $skuCounts[$id] ?? 0;
                $reasons = [];
                if ($expiry !== null && $expiry < $firstDay) {
                    $reasons[] = 'expired';
                } elseif ($expiry !== null && $expiry <= $lastDay) {
                    $reasons[] = 'expiring';
                }
                if ($skuCount === 0) {
                    $reasons[] = 'unlinked';
                }
                $current = $files[$id] ?? ['number' => null, 'default' => false, 'issues' => []];
                if ($current['number'] === null) {
                    $reasons[] = 'no_published_revision';
                } elseif (!$current['default'] && !(int)$row['require_translation']) {
                    $reasons[] = 'missing_default_revision';
                }
                foreach ($current['issues'] as $issue) {
                    foreach ($issue['reasons'] as $reason) {
                        if (!in_array($reason, $reasons, true)) {
                            $reasons[] = $reason;
                        }
                    }
                }
                if ($reasons) {
                    yield [
                        'attachment_id' => $id,
                        'title' => (string)$row['title'],
                        'revision_number' => $current['number'],
                        'sku_count' => $skuCount,
                        'reasons' => $reasons,
                        'expiry' => $expiry,
                        'file_issues' => $current['issues'],
                    ];
                }
            }
        } while (count($rows) === self::BATCH_SIZE);
    }
    /** Read every current scope, including withdrawn and quarantined revisions, in bounded batches. */
    private function currentFiles($connection, string $table, array $ids, bool $verify, bool $scanRequired): array
    {
        $result = [];
        $last = 0;
        do {
            $select = $connection->select()->from(['r' => $table], [
                'revision_id', 'attachment_id', 'revision_number', 'file_store_id', 'review_state', 'scan_state'
            ])->where('r.attachment_id IN (?)', $ids)->where('r.is_current = ?', 1)
                ->where('r.revision_id > ?', $last)->order('r.revision_id ASC')->limit(self::BATCH_SIZE);
            if ($verify) {
                $select->columns(['storage_key', 'file_size', 'sha256'], 'r');
            }
            $rows = $connection->fetchAll($select);
            foreach ($rows as $row) {
                $last = (int)$row['revision_id'];
                $id = (int)$row['attachment_id'];
                $number = (int)$row['revision_number'];
                $scope = (int)$row['file_store_id'];
                $result[$id]['number'] = max($result[$id]['number'] ?? 0, $number);
                $result[$id]['default'] = ($result[$id]['default'] ?? false) || $scope === 0;
                $result[$id]['issues'] ??= [];
                $reasons = [];
                if ($row['review_state'] !== 'approved') {
                    $reasons[] = match ($row['review_state']) {
                        'withdrawn' => 'review_withdrawn',
                        'quarantined' => 'review_quarantined',
                        default => 'review_unapproved',
                    };
                }
                if (!in_array($row['scan_state'], $scanRequired ? ['clean'] : ['clean', 'unscanned'], true)) {
                    $reasons[] = 'scan_required_or_blocked';
                }
                if ($verify) {
                    try {
                        $this->storage->read($row);
                    } catch (LocalizedException $error) {
                        $reasons[] = 'file_missing_or_invalid';
                    }
                }
                if ($reasons) {
                    $result[$id]['issues'][] = [
                        'store_id' => $scope, 'revision_number' => $number, 'reasons' => $reasons
                    ];
                }
            }
        } while (count($rows) === self::BATCH_SIZE);
        return $result;
    }

}
