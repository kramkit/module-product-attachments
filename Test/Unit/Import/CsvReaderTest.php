<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Import;

use KramKit\ProductAttachments\Model\Import\CsvReader;
use PHPUnit\Framework\TestCase;

class CsvReaderTest extends TestCase
{
    private const HEADER = 'external_id,attachment_id,lock_version,skus,excluded_skus,rules';

    public function testPreservesUnicodeSkusAndStableExternalKeys(): void
    {
        $result = $this->read([
            ['0', '2', '3', '["0","東京-1","A,B"]', '["Crème"]', '[{"category_id":4,"attribute_code":"approved","option_id":0}]'],
            ['kb:manual.2', '3', '1', '[]', '[]', '[{"category_id":12}]'],
        ]);
        self::assertSame([], $result['errors']);
        self::assertSame('0', $result['rows'][2]['external_id']);
        self::assertSame(['0', '東京-1', 'A,B'], $result['rows'][2]['skus']);
        self::assertSame(['Crème'], $result['rows'][2]['excluded_skus']);
        self::assertSame(['category_id' => 4, 'attribute_code' => 'approved', 'option_id' => 0], $result['rows'][2]['rules'][0]);
        self::assertSame(['category_id' => 12, 'attribute_code' => '', 'option_id' => 0], $result['rows'][3]['rules'][0]);
    }

    public function testReportsDuplicateKeysDuplicateDocumentsAndInvalidInputAtTheirRows(): void
    {
        $result = $this->read([
            ['manual', '2', '3', '[]', '[]', '[{"category_id":4}]'],
            ['manual', '3', '3', '[]', '[]', '[{"category_id":7}]'],
            ['manual-2', '2', '3', '[]', '[]', '[{"category_id":8}]'],
            ['manual-3', '3', '3', '{}', '[]', '[]'],
            ['manual-4', '4', '3', '[]', '[]', '[{"attribute_code":"approved"}]'],
            ['manual-5', '5', '3', '[]', '[]', '[{"attribute_code":"approved","option_id":null}]'],
            ['manual-6', '6', '0', '[]', '[]', '[]'],
            'manual-7,7,3,[],[],"[]',
            'manual-8,8,3,[],[],"[]"unexpected',
        ]);
        self::assertSame([2], array_keys($result['rows']));
        self::assertSame([3, 4, 5, 6, 7, 8, 9, 10], array_keys($result['errors']));
    }

    private function read(array $rows): array
    {
        $path = tempnam(sys_get_temp_dir(), 'assignments-');
        $stream = fopen($path, 'wb');
        fwrite($stream, "\xEF\xBB\xBF" . self::HEADER . "\n");
        foreach ($rows as $row) {
            if (is_array($row)) {
                fputcsv($stream, $row, ',', '"', '');
            } else {
                fwrite($stream, $row . "\n");
            }
        }
        fclose($stream);
        try {
            return (new CsvReader())->read($path);
        } finally {
            unlink($path);
        }
    }
}
