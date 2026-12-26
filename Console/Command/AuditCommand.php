<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Console\Command;

use DateTimeImmutable;
use DateTimeZone;
use KramKit\ProductAttachments\Model\Audit;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/** Emits one JSON object per line, ending with a summary on successful completion. */
class AuditCommand extends Command
{
    public function __construct(private readonly Audit $audit)
    {
        parent::__construct('kramkit:attachments:audit');
    }

    protected function configure(): void
    {
        $this->setDescription('Audit active product documents and emit JSON lines.')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Inclusive expiry window in days (0–3650)', '30')
            ->addOption('verify-files', null, InputOption::VALUE_NONE, 'Verify all published scope files and checksums');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $value = $input->getOption('days');
        if (!is_string($value) || !preg_match('/^[0-9]+$/D', $value)
            || strlen(ltrim($value, '0')) > 4 || (int)$value > Audit::MAX_DAYS
        ) {
            $this->write($output, ['type' => 'error', 'message' => 'Days must be an integer between 0 and 3650.']);
            return Command::INVALID;
        }
        $count = 0;
        try {
            $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
            foreach ($this->audit->findings($today, (int)$value, (bool)$input->getOption('verify-files')) as $finding) {
                $this->write($output, ['type' => 'finding'] + $finding);
                ++$count;
            }
            $this->write($output, ['type' => 'summary', 'findings' => $count]);
            return $count > 0 ? Command::FAILURE : Command::SUCCESS;
        } catch (Throwable $error) {
            $this->write($output, ['type' => 'error', 'message' => 'The audit could not be completed.']);
            return Command::INVALID;
        }
    }

    private function write(OutputInterface $output, array $record): void
    {
        $output->writeln(
            json_encode($record, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE),
            OutputInterface::OUTPUT_RAW
        );
    }
}
