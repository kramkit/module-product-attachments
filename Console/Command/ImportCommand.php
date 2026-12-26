<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Console\Command;

use KramKit\ProductAttachments\Model\Import\AssignmentSync;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ImportCommand extends Command
{
    public function __construct(
        private readonly AssignmentSync $sync,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct('kramkit:attachments:assignments:sync');
    }

    protected function configure(): void
    {
        $this->setDescription('Preview, apply or roll back a CSV of document assignments.')
            ->addArgument('file', InputArgument::OPTIONAL, 'Local CSV file')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Write the validated changes')
            ->addOption('rollback', null, InputOption::VALUE_REQUIRED, 'Assignment run ID to reverse');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = $input->getArgument('file');
        $rollback = $input->getOption('rollback');
        $apply = (bool)$input->getOption('apply');
        try {
            if (($path === null) === ($rollback === null)) {
                throw new LocalizedException(__('Provide a CSV file or an assignment run ID with --rollback.'));
            }
            $result = $rollback === null ? $this->sync->sync($path, $apply) : $this->sync->rollback($rollback, $apply);
            $this->write($output, ['mode' => $apply ? 'apply' : 'dry_run'] + $result);
            return empty($result['errors']) ? Command::SUCCESS : Command::FAILURE;
        } catch (LocalizedException $error) {
            $this->write($output, ['error' => $error->getMessage()]);
            return Command::INVALID;
        } catch (\Throwable $error) {
            $this->logger->error('Product attachment assignment sync failed.', ['exception' => $error]);
            $this->write($output, ['error' => 'Assignment sync could not be completed. Check the application log and review current coverage before retrying.']);
            return Command::FAILURE;
        }
    }

    private function write(OutputInterface $output, array $result): void
    {
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
    }
}
