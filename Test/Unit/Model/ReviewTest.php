<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Model;

use KramKit\ProductAttachments\Model\ChangeLog;
use KramKit\ProductAttachments\Model\DocumentQuery;
use KramKit\ProductAttachments\Model\Review;
use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use KramKit\ProductAttachments\Model\Storage\Scanner;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class ReviewTest extends TestCase
{
    public function testDetectionWhileEditingBlocksAllCopiesAndLogsTheirLatestVersions(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $changeLog = $this->createMock(ChangeLog::class);
        $scanner = $this->createMock(Scanner::class);
        $scanner->expects(self::once())->method('scan')->with('manual')->willReturn('quarantined');
        $review = $this->review($connection, $scanner, $changeLog);
        // The submitting form used version 2. Another administrator saved version 3 during the scan.
        $connection->expects(self::once())->method('fetchPairs')->willReturn([7 => '3', 9 => '8']);
        $writes = [];
        $connection->expects(self::exactly(3))->method('update')
            ->willReturnCallback(static function ($table, $values, $where) use (&$writes): int {
                unset($values['updated_at']);
                $writes[] = [$table, $values, $where];
                return 1;
            });
        $entries = [];
        $changeLog->expects(self::exactly(2))->method('record')
            ->willReturnCallback(static function ($id, $action, $version, $actor, $info) use (&$entries): void {
                $entries[] = [$id, $action, $version, $actor, $info['source_revision_id']];
            });
        $connection->expects(self::once())->method('commit');
        self::assertSame('quarantined', $review->decide(7, 12, 2, 41, 'rescan'));
        self::assertSame([
            ['kramkit_attachment_revision', ['review_state' => 'quarantined', 'scan_state' => 'quarantined'],
                ['sha256 = ?' => hash('sha256', 'manual')]],
            ['kramkit_attachment', ['lock_version' => 4], ['attachment_id = ?' => 7]],
            ['kramkit_attachment', ['lock_version' => 9], ['attachment_id = ?' => 9]],
        ], $writes);
        self::assertSame([[7, 'rescan', 4, 41, 12], [9, 'quarantine', 9, 41, 12]], $entries);
    }

    public function testCleanScanCannotOverwriteAConcurrentEdit(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $scanner = $this->createStub(Scanner::class);
        $scanner->method('scan')->willReturn('clean');
        $review = $this->review($connection, $scanner, $this->createStub(ChangeLog::class));
        $connection->expects(self::once())->method('fetchOne')->willReturn('3');
        $connection->expects(self::never())->method('update');
        $connection->expects(self::once())->method('rollBack');
        $this->expectException(LocalizedException::class);
        $review->decide(7, 12, 2, 41, 'approve');
    }

    private function review(AdapterInterface $connection, Scanner $scanner, ChangeLog $changeLog): Review
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $select = $this->createStub(Select::class);
        foreach (['from', 'where', 'order', 'forUpdate'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('__toString')->willReturn('SELECT attachment_id FROM kramkit_attachment_revision');
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn([
            'attachment_id' => 7, 'revision_id' => 12, 'lock_version' => 2, 'review_state' => 'pending',
            'scan_state' => 'unscanned', 'sha256' => hash('sha256', 'manual'),
        ]);
        $query = $this->createStub(DocumentQuery::class);
        $query->method('historical')->willReturn($select);
        $storage = $this->createStub(PrivateStorage::class);
        $storage->method('read')->willReturn('manual');
        $scanner->method('required')->willReturn(true);
        return new Review($resource, $query, $storage, $scanner, $changeLog);
    }
}
