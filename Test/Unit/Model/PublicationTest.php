<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Model;

use KramKit\ProductAttachments\Model\Publication;
use PHPUnit\Framework\TestCase;

class PublicationTest extends TestCase
{
    private const ROW = [
        'is_active' => '1',
        'valid_from' => '2026-05-01',
        'valid_until' => '2026-05-31',
        'store_ids' => '[1,3]',
        'group_ids' => '[0,2]',
    ];

    public function testBothScopeAndDayMustMatch(): void
    {
        $policy = new Publication();
        foreach (['2026-05-01', '2026-05-14', '2026-05-31'] as $day) {
            self::assertTrue($policy->allows(self::ROW, 1, 0, $day));
            self::assertTrue($policy->allows(self::ROW, 3, 2, $day));
            self::assertFalse($policy->allows(self::ROW, 2, 2, $day));
            self::assertFalse($policy->allows(self::ROW, 1, 1, $day));
            self::assertFalse($policy->allows(['is_active' => '0'] + self::ROW, 1, 0, $day));
        }
        self::assertFalse($policy->allows(self::ROW, 1, 0, '2026-04-30'));
        self::assertFalse($policy->allows(self::ROW, 1, 0, '2026-06-01'));
    }

    public function testOnlyExplicitEmptyListsGrantUnrestrictedAccess(): void
    {
        $policy = new Publication();
        $all = ['valid_from' => null, 'valid_until' => null, 'group_ids' => '[]', 'store_ids' => '[]'] + self::ROW;
        self::assertTrue($policy->allows($all, 4, 5, '2030-06-01'));
        self::assertTrue($policy->allows($all, 4, 0, '2022-06-01'));
        self::assertFalse($policy->allows($all, 0, 0, '2026-05-01'));
        self::assertFalse($policy->allows($all, 4, -1, '2026-05-01'));
        foreach (['', 'null', '1', '{}', '[true]', '[1,"2"]', '[1,-1]', '[1', '[[]]'] as $invalid) {
            foreach (['store_ids', 'group_ids'] as $key) {
                self::assertFalse($policy->allows([$key => $invalid] + $all, 1, 1, '2026-05-01'), $invalid);
            }
        }
    }
}
