<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Order;

use KramKit\ProductAttachments\Model\Order\GuestToken;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class GuestTokenTest extends TestCase
{
    public function testSignatureScopeExpirationAndKeyRotation(): void
    {
        $key = str_repeat('x', 32);
        $now = 1_798_236_000;
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturnCallback(static function (string $path) use (&$key): string {
            self::assertSame(Encryptor::PARAM_CRYPT_KEY, $path);
            return $key;
        });
        $clock = $this->createStub(DateTime::class);
        $clock->method('gmtTimestamp')->willReturnCallback(static function () use (&$now): int {
            return $now;
        });
        $tokens = new GuestToken($config, $clock);
        $token = $tokens->issue(77, 3, 'buyer@example.test');
        self::assertNotNull($token);
        self::assertStringNotContainsString('buyer', $token);
        self::assertTrue($tokens->permits($token, 77, 3, 'buyer@example.test'));
        self::assertFalse($tokens->permits($token, 78, 3, 'buyer@example.test'));
        self::assertFalse($tokens->permits($token, 77, 4, 'buyer@example.test'));
        self::assertFalse($tokens->permits($token, 77, 3, 'changed@example.test'));
        self::assertFalse($tokens->permits($token . '0', 77, 3, 'buyer@example.test'));
        $now += 1799;
        self::assertTrue($tokens->permits($token, 77, 3, 'buyer@example.test'));
        $now++;
        self::assertFalse($tokens->permits($token, 77, 3, 'buyer@example.test'));
        $token = $tokens->issue(77, 3, 'buyer@example.test');
        $key .= ' ' . str_repeat('y', 32);
        self::assertFalse($tokens->permits($token, 77, 3, 'buyer@example.test'));
        $key = '';
        self::assertNull($tokens->issue(77, 3, 'buyer@example.test'));
    }
}
