<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storage;

use KramKit\ProductAttachments\Model\Storage\Scanner;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class ScannerTest extends TestCase
{
    public function testVerdictsAreStrictAndQuarantineIsNeverClean(): void
    {
        $scanner = $this->scanner(null);
        self::assertSame('clean', $scanner->verdict('stream: OK'));
        self::assertSame('quarantined', $scanner->verdict('stream: Test.Signature FOUND'));
        foreach ([
            '',
            'stream: ERROR',
            'stream: OK extra',
            "stream: OK\n",
            'OK',
            'stream: FOUND',
            "stream: First\0Second FOUND",
            "stream: First\rSecond FOUND",
        ] as $reply) {
            try {
                $scanner->verdict($reply);
                self::fail('An invalid scanner response was accepted.');
            } catch (LocalizedException $error) {
                self::assertNotEmpty($error->getMessage());
            }
        }
    }

    public function testUnconfiguredScannerLeavesFilesUnscanned(): void
    {
        $scanner = $this->scanner(null);
        self::assertFalse($scanner->required());
        self::assertSame('unscanned', $scanner->scan('document'));
    }

    public function testScanLimitAlertFailsClosedWithoutQuarantine(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The scanner reached a configured scan limit.');
        $this->scanner(null)->verdict('stream: Heuristics.Limits.Exceeded.MaxFileSize FOUND');
    }

    public function testInvalidOrUnavailableConfigurationFailsClosed(): void
    {
        foreach (['', 'tcp://example.test:3310', "bad\0path", 42, '/nonexistent-' . bin2hex(random_bytes(16))] as $path) {
            $scanner = $this->scanner($path);
            self::assertTrue($scanner->required());
            try {
                $scanner->scan('document');
                self::fail('An unavailable scanner was accepted.');
            } catch (LocalizedException $error) {
                self::assertNotEmpty($error->getMessage());
                self::assertStringNotContainsString((string)$path === '' ? 'tcp://' : (string)$path, $error->getMessage());
            }
        }
    }

    private function scanner(mixed $path): Scanner
    {
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturn($path);
        return new Scanner($deployment);
    }
}
