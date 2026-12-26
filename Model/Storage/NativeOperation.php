<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Storage;

use ErrorException;

/** Converts warnings from a single native operation into a failure without exposing its arguments. */
class NativeOperation
{
    public static function run(callable $operation): mixed
    {
        set_error_handler(
            static function (int $severity): never {
                throw new ErrorException('The operation failed.', 0, $severity);
            },
            E_WARNING | E_NOTICE
        );
        try {
            return $operation();
        } catch (ErrorException $error) {
            return false;
        } finally {
            restore_error_handler();
        }
    }
}
