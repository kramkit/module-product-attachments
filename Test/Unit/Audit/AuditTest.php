<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Audit;

use DateTimeImmutable;
use KramKit\ProductAttachments\Model\Assignment\EffectiveAssignments;
use KramKit\ProductAttachments\Model\Audit;
use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use KramKit\ProductAttachments\Model\Storage\Scanner;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class AuditTest extends TestCase
{
    public function testReportsPublishedScopesAndEffectiveLinks(): void
    {
        $documents = [
            $this->document(1, '2026-12-25'),
            $this->document(2, '2026-12-26'),
            $this->document(3, '2027-01-25'),
            $this->document(4, '2027-01-26'),
            $this->document(5, null),
        ];
        $files = [
            $this->file(1, 0, 2, 'withdrawn', 'clean'),
            $this->file(1, 4, 3, 'approved', 'unscanned'),
            $this->file(2, 0, 4, 'approved', 'clean'),
            $this->file(3, 0, 5, 'approved', 'clean'),
            $this->file(4, 0, 6, 'approved', 'clean'),
        ];
        $files[1]['storage_key'] = 'bad';
        $connection = new AuditTestConnection([
            $documents,
            [['attachment_id' => 1, 'sku_count' => 3], ['attachment_id' => 2, 'sku_count' => 2],
                ['attachment_id' => 3, 'sku_count' => 1], ['attachment_id' => 4, 'sku_count' => 1]],
            $files,
        ]);
        $storage = $this->createMock(PrivateStorage::class);
        $storage->expects(self::exactly(5))->method('read')->willReturnCallback(static function (array $revision): string {
            if ($revision['storage_key'] === 'bad') {
                throw new LocalizedException(__('Unavailable'));
            }
            return 'file';
        });
        $assignments = $this->createMock(EffectiveAssignments::class);
        $assignments->expects(self::once())->method('links')->with(null, [1, 2, 3, 4, 5])
            ->willReturn($this->createStub(Select::class));
        $findings = iterator_to_array($this->audit($connection, $storage, $assignments, true)->findings(
            new DateTimeImmutable('2026-12-26T00:00:00Z'),
            30,
            true
        ));
        self::assertSame([1, 2, 3, 5], array_column($findings, 'attachment_id'));
        self::assertSame(['expired', 'review_withdrawn', 'scan_required_or_blocked', 'file_missing_or_invalid'], $findings[0]['reasons']);
        self::assertSame(3, $findings[0]['revision_number']);
        self::assertSame(3, $findings[0]['sku_count']);
        self::assertSame([0, 4], array_column($findings[0]['file_issues'], 'store_id'));
        self::assertSame(['expiring'], $findings[1]['reasons']);
        self::assertSame(['expiring'], $findings[2]['reasons']);
        self::assertSame(['unlinked', 'no_published_revision'], $findings[3]['reasons']);
        self::assertNull($findings[3]['revision_number']);
        self::assertStringNotContainsString('storage_key', json_encode($findings, JSON_THROW_ON_ERROR));
        self::assertContains(['where', ['r.is_current = ?', 1]], $connection->queries[2]->calls);
        self::assertSame(['r' => 'prefix_kramkit_attachment_revision'], $connection->queries[2]->calls[0][1][0]);
    }

    public function testUsesBoundedKeysetsAndSkipsFileReadsWhenDisabled(): void
    {
        $rows = [];
        $counts = [];
        $files = [];
        for ($id = 1; $id <= 200; ++$id) {
            $rows[] = $this->document($id, null);
            $counts[] = ['attachment_id' => $id, 'sku_count' => 1];
            $files[] = $this->file($id, 0, 1, 'approved', 'unscanned');
        }
        $connection = new AuditTestConnection([$rows, $counts, $files, [], [$this->document(201, null)], [], []]);
        $storage = $this->createMock(PrivateStorage::class);
        $storage->expects(self::never())->method('read');
        $assignments = $this->createStub(EffectiveAssignments::class);
        $assignments->method('links')->willReturn($this->createStub(Select::class));
        $findings = iterator_to_array($this->audit($connection, $storage, $assignments, false)->findings(
            new DateTimeImmutable('2026-12-26T00:00:00Z'),
            0,
            false
        ));
        self::assertCount(1, $findings);
        self::assertSame(201, $findings[0]['attachment_id']);
        self::assertSame(['unlinked', 'no_published_revision'], $findings[0]['reasons']);
        self::assertContains(['limit', [200]], $connection->queries[0]->calls);
        self::assertContains(['where', ['a.attachment_id > ?', 200]], $connection->queries[4]->calls);
        self::assertCount(7, $connection->queries);
    }

    public function testRejectsOutOfRangeWindowBeforeDatabaseAccess(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');
        $this->expectException(\InvalidArgumentException::class);
        iterator_to_array((new Audit(
            $resource,
            $this->createStub(PrivateStorage::class),
            $this->createStub(EffectiveAssignments::class),
            $this->createStub(Scanner::class)
        ))->findings(new DateTimeImmutable(), Audit::MAX_DAYS + 1, false));
    }

    private function audit(
        AuditTestConnection $connection,
        PrivateStorage $storage,
        EffectiveAssignments $assignments,
        bool $required
    ): Audit {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnCallback(static fn(string $name): string => 'prefix_' . $name);
        $scanner = $this->createStub(Scanner::class);
        $scanner->method('required')->willReturn($required);
        return new Audit($resource, $storage, $assignments, $scanner);
    }

    private function document(int $id, ?string $expiry): array
    {
        return ['attachment_id' => $id, 'title' => 'Café <manual>', 'valid_until' => $expiry, 'require_translation' => 0];
    }

    private function file(int $id, int $scope, int $number, string $review, string $scan): array
    {
        return [
            'revision_id' => $id * 10 + $scope, 'attachment_id' => $id, 'revision_number' => $number,
            'file_store_id' => $scope, 'review_state' => $review, 'scan_state' => $scan,
            'storage_key' => 'key', 'file_size' => 4, 'sha256' => str_repeat('a', 64),
        ];
    }
}
