<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Model;

use KramKit\ProductAttachments\Model\Config;
use KramKit\ProductAttachments\Model\DocumentAccess;
use KramKit\ProductAttachments\Model\Publication;
use KramKit\ProductAttachments\Model\Storage\Scanner;
use PHPUnit\Framework\TestCase;

class DocumentAccessTest extends TestCase
{
    public function testTranslationAndFallbackRespectStoreAndRequirement(): void
    {
        $access = $this->access();
        $row = $this->row();
        self::assertSame([], $access->explain($row, 2, 0, '2026-12-26'));
        self::assertContains('missing_translation', $access->explain(
            array_replace($row, ['require_translation' => 1]),
            2,
            0,
            '2026-12-26'
        ));
        self::assertSame([], $access->explain(
            array_replace($row, ['require_translation' => 1, 'file_store_id' => 2]),
            2,
            0,
            '2026-12-26'
        ));
        self::assertContains('missing_translation', $access->explain(
            array_replace($row, ['file_store_id' => 3]),
            2,
            0,
            '2026-12-26'
        ));
    }

    public function testSelectUsesLocalizedMetadataAndFiltersUnauthorizedRows(): void
    {
        $row = array_replace($this->row(), [
            'file_store_id' => 2, 'local_title' => 'Café 東京', 'local_description' => 'Localized',
        ]);
        $blocked = array_replace($row, ['review_state' => 'withdrawn']);
        $result = $this->access()->select([$row, $blocked], 2, 0);
        self::assertCount(1, $result);
        self::assertSame('Café 東京', $result[0]['title']);
        self::assertSame('Localized', $result[0]['description']);
    }

    public function testDisabledInvalidAndRestrictedScopesFailClosed(): void
    {
        self::assertContains('store_disabled', $this->access(false)->explain($this->row(), 2, 0, '2026-12-26'));
        $access = $this->access();
        foreach (['{}', 'null', '[0]', '["2"]', 'invalid'] as $invalid) {
            self::assertContains('invalid_scope', $access->explain(
                array_replace($this->row(), ['store_ids' => $invalid]),
                2,
                0,
                '2026-12-26'
            ));
        }
        $row = array_replace($this->row(), ['store_ids' => '[3]', 'group_ids' => '[4]']);
        self::assertSame(['store', 'customer_group'], $access->explain($row, 2, 0, '2026-12-26'));
        self::assertSame([], $access->explain($row, 3, 4, '2026-12-26'));
        self::assertContains('store', $access->explain($this->row(), 0, 0, '2026-12-26'));
        self::assertContains('customer_group', $access->explain($this->row(), 2, -1, '2026-12-26'));
    }

    public function testDatesModesAndReviewStatesAreEnforced(): void
    {
        $access = $this->access(true, true);
        $row = array_replace($this->row(), [
            'valid_from' => '2026-12-26', 'valid_until' => '2026-12-27', 'scan_state' => 'clean',
        ]);
        self::assertSame([], $access->explain($row, 2, 0, '2026-12-26'));
        self::assertSame([], $access->explain($row, 2, 0, '2026-12-27'));
        self::assertContains('scheduled', $access->explain($row, 2, 0, '2026-12-25'));
        self::assertContains('expired', $access->explain($row, 2, 0, '2026-12-28'));
        self::assertContains('access_mode', $access->explain($row, 2, 0, '2026-12-26', 'purchase'));
        self::assertContains('inactive', $access->explain(array_replace($row, ['is_active' => 0]), 2, 0, '2026-12-26'));
        foreach (['pending', 'withdrawn', 'quarantined'] as $state) {
            self::assertContains('review_' . $state, $access->explain(
                array_replace($row, ['review_state' => $state]),
                2,
                0,
                '2026-12-26'
            ));
        }
        foreach (['unscanned', 'quarantined', 'unknown'] as $state) {
            self::assertContains('scan_required_or_blocked', $access->explain(
                array_replace($row, ['scan_state' => $state]),
                2,
                0,
                '2026-12-26'
            ));
        }
        self::assertContains('scan_required_or_blocked', $this->access()->explain(
            array_replace($row, ['scan_state' => 'quarantined']),
            2,
            0,
            '2026-12-26'
        ));
    }

    private function access(bool $enabled = true, bool $scanRequired = false): DocumentAccess
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $scanner = $this->createStub(Scanner::class);
        $scanner->method('required')->willReturn($scanRequired);
        return new DocumentAccess($config, new Publication(), $scanner);
    }

    private function row(): array
    {
        return [
            'access_mode' => 'catalog', 'review_state' => 'approved', 'scan_state' => 'unscanned',
            'file_store_id' => 0, 'require_translation' => 0, 'is_active' => 1,
            'valid_from' => null, 'valid_until' => null, 'store_ids' => '[]', 'group_ids' => '[]',
            'title' => 'Manual', 'description' => 'Description',
        ];
    }
}
