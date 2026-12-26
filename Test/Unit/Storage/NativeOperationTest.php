<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storage;

use KramKit\ProductAttachments\Model\Storage\NativeOperation;
use PHPUnit\Framework\TestCase;

class NativeOperationTest extends TestCase
{
    public function testConvertsNativeWarningsAndRestoresPreviousHandler(): void
    {
        $warnings = 0;
        set_error_handler(static function () use (&$warnings): bool {
            ++$warnings;
            return true;
        });
        try {
            $path = sys_get_temp_dir() . '/missing-' . bin2hex(random_bytes(16));
            self::assertFalse(NativeOperation::run(static fn() => fopen($path, 'rb')));
            self::assertSame(0, $warnings);
            trigger_error('Handler restored', E_USER_WARNING);
            self::assertSame(1, $warnings);
            self::assertSame('ok', NativeOperation::run(static fn() => 'ok'));
        } finally {
            restore_error_handler();
        }
    }
}
