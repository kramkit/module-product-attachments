<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Model;

use KramKit\ProductAttachments\Model\AttachmentInput;
use KramKit\ProductAttachments\Model\Publication;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class AttachmentInputTest extends TestCase
{
    private const DATA = [
        'attachment_id' => 0,
        'lock_version' => 0,
        'title' => '  Notice été – 東京  ',
        'description' => 'Crème & Kaffee',
        'document_type' => 'manual',
        'skus' => " 0\nMX-02\r\nMX-02\r A,B \n",
        'is_active' => '1',
        'sort_order' => '0',
        'store_ids' => [1, 3, 1],
        'group_ids' => [0, 2, 0],
        'valid_from' => '2028-02-29',
        'valid_until' => '2028-02-29',
    ];

    public function testPreservesUnicodeAndGuestGroupAndIgnoresUntrustedFileMetadata(): void
    {
        $values = (new AttachmentInput(new Publication()))->normalize(self::DATA + [
            'storage_key' => 'arbitrary',
            'file_size' => 1,
            'revision_number' => 15,
            'sha256' => 'arbitrary',
        ]);
        self::assertSame('Notice été – 東京', $values['fields']['title']);
        self::assertSame('Crème & Kaffee', $values['fields']['description']);
        self::assertSame(['0', 'MX-02', 'A,B'], $values['skus']);
        self::assertSame([1, 3], $values['stores']);
        self::assertSame([0, 2], $values['groups']);
        self::assertSame(0, $values['fields']['sort_order']);
        self::assertSame('2028-02-29', $values['fields']['valid_until']);
        foreach (['storage_key', 'file_size', 'revision_number', 'sha256'] as $field) {
            self::assertArrayNotHasKey($field, $values['fields']);
        }
    }

    public function testLimitsAndInvalidSelectionsFailBeforePersistence(): void
    {
        $input = new AttachmentInput(new Publication());
        $valid = $input->normalize(['skus' => implode("\n", range(1, 500))] + self::DATA);
        self::assertCount(500, $valid['skus']);
        foreach ([
            ['skus' => ' '], ['skus' => str_repeat('S', 65)], ['skus' => implode("\n", range(1, 501))],
            ['store_ids' => [0]], ['group_ids' => [-1]], ['group_ids' => null], ['store_ids' => ''],
            ['is_active' => 2], ['document_type' => 'unknown'], ['title' => '  '],
            ['valid_from' => '2025-02-29'], ['valid_until' => '2028-02-28'], ['valid_until' => '03/01/2028'],
            ['title' => str_repeat('字', 201)], ['title' => "name\0"], ['description' => str_repeat('x', 2001)],
            ['sort_order' => '65536'], ['lock_version' => 5], ['attachment_id' => 4], ['attachment_id' => -1],
        ] as $invalid) {
            try {
                $input->normalize($invalid + self::DATA);
                self::fail('Accepted an invalid ' . array_key_first($invalid));
            } catch (LocalizedException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }
}
