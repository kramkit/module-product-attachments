<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Import;

use KramKit\ProductAttachments\Model\Assignment\AssignmentEditor;
use KramKit\ProductAttachments\Model\Assignment\AssignmentPreview;
use KramKit\ProductAttachments\Model\Assignment\CatalogSkus;
use KramKit\ProductAttachments\Model\Assignment\RuleMatcher;
use KramKit\ProductAttachments\Model\Import\AssignmentSync;
use KramKit\ProductAttachments\Model\Import\CsvReader;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class AssignmentSyncTest extends TestCase
{
    private const ROW = [
        'external_id' => 'key-a',
        'attachment_id' => 1,
        'lock_version' => 2,
        'skus' => ['TK-1'],
        'excluded_skus' => [],
        'rules' => [],
    ];
    private const STATE = ['external_id' => 'key-a', 'skus' => [5], 'excluded_skus' => [], 'rules' => []];

    public function testIdempotentResubmissionAcceptsOldVersionOnlyForIdenticalState(): void
    {
        $editor = $this->createMock(AssignmentEditor::class);
        $editor->method('versions')->with([1], true)->willReturn([1 => 3]);
        $editor->method('state')->with(1, true)->willReturn(self::STATE);
        $editor->method('keyOwner')->with('key-a')->willReturn(1);
        $editor->expects(self::never())->method('verifyVersion');
        $editor->expects(self::never())->method('change');
        $catalog = $this->createStub(CatalogSkus::class);
        $catalog->method('resolve')->willReturnMap([[['TK-1'], [5]], [[], []]]);
        $result = $this->sync([2 => self::ROW], $editor, $catalog)->sync('sample.csv', true);
        self::assertSame([], $result['errors']);
        self::assertSame(0, $result['changed']);
        self::assertFalse($result['rows'][2]['change_required']);
        self::assertNull($result['run_id']);
    }

    public function testInvalidSkuStopsAllRowsInAnApply(): void
    {
        $editor = $this->createMock(AssignmentEditor::class);
        $editor->method('versions')->with([1, 2], true)->willReturn([1 => 2, 2 => 2]);
        $editor->method('state')->willReturn(self::STATE);
        $editor->expects(self::never())->method('change');
        $catalog = $this->createStub(CatalogSkus::class);
        $catalog->method('resolve')->willReturnCallback(static function (array $skus): array {
            if ($skus === ['MISSING']) {
                throw new LocalizedException(__('Unknown SKU.'));
            }
            return $skus ? [11] : [];
        });
        $rows = [2 => self::ROW, 3 => ['attachment_id' => 2, 'skus' => ['MISSING']] + self::ROW];
        $result = $this->sync($rows, $editor, $catalog)->sync('sample.csv', true);
        self::assertSame([3 => 'Unknown SKU.'], $result['errors']);
        self::assertTrue($result['rows'][2]['change_required']);
        self::assertSame(0, $result['changed']);
    }

    private function sync(array $rows, AssignmentEditor $editor, CatalogSkus $catalog): AssignmentSync
    {
        $resource = $this->createStub(ResourceConnection::class);
        $db = $this->createMock(AdapterInterface::class);
        $db->expects(self::once())->method('beginTransaction');
        $db->expects(self::once())->method('commit');
        $resource->method('getConnection')->willReturn($db);
        $reader = $this->createMock(CsvReader::class);
        $reader->method('read')->with('sample.csv')->willReturn(['rows' => $rows, 'errors' => []]);
        return new AssignmentSync(
            $resource,
            $reader,
            $editor,
            $this->createStub(AssignmentPreview::class),
            $catalog,
            $this->createStub(RuleMatcher::class)
        );
    }
}
