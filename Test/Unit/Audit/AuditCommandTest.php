<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Audit;

use KramKit\ProductAttachments\Console\Command\AuditCommand;
use KramKit\ProductAttachments\Model\Audit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class AuditCommandTest extends TestCase
{
    public function testEmitsRawJsonLinesAndFailureForFindings(): void
    {
        $audit = $this->createMock(Audit::class);
        $audit->expects(self::once())->method('findings')->willReturn([
            ['attachment_id' => 12, 'title' => 'Café <manual>', 'revision_number' => 2,
                'sku_count' => 0, 'reasons' => ['unlinked'], 'expiry' => null],
        ]);
        $tester = new CommandTester(new AuditCommand($audit));
        self::assertSame(1, $tester->execute(['--days' => '0', '--verify-files' => true]));
        $lines = explode("\n", trim($tester->getDisplay()));
        self::assertSame('Café <manual>', json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR)['title']);
        self::assertSame(['type' => 'summary', 'findings' => 1], json_decode($lines[1], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testCleanAuditAndInvalidOptions(): void
    {
        $audit = $this->createMock(Audit::class);
        $audit->expects(self::once())->method('findings')->willReturn([]);
        $tester = new CommandTester(new AuditCommand($audit));
        self::assertSame(0, $tester->execute([]));
        self::assertSame(['type' => 'summary', 'findings' => 0], json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR));
        foreach (['-1', '3651', '1.5', 'abc', '999999999999999999999999'] as $value) {
            self::assertSame(2, $tester->execute(['--days' => $value]));
            self::assertSame('error', json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR)['type']);
        }
    }

    public function testFailureDoesNotExposeSensitiveExceptionDetails(): void
    {
        $audit = $this->createStub(Audit::class);
        $audit->method('findings')->willThrowException(new \RuntimeException('/private/path'));
        $tester = new CommandTester(new AuditCommand($audit));
        self::assertSame(2, $tester->execute([]));
        self::assertStringNotContainsString('/private/path', $tester->getDisplay());
        self::assertSame('error', json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR)['type']);
    }
}
