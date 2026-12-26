<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Console\Command;

use KramKit\ProductAttachments\Model\Assignment\RuleIndexer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ReindexCommand extends Command
{
    public function __construct(
        private readonly RuleIndexer $indexer,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct('kramkit:attachments:assignments:reindex');
    }

    protected function configure(): void
    {
        $this->setDescription('Rebuild the product attachment rule index.')
            ->addOption('attachment-id', null, InputOption::VALUE_REQUIRED, 'Limit reindexing to one document ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = $input->getOption('attachment-id');
        if ($id !== null && !filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]])) {
            $output->writeln('<error>Enter a valid attachment ID.</error>');
            return Command::INVALID;
        }
        try {
            $count = $this->indexer->run($id === null ? null : (int)$id);
            if ($count === null) {
                $output->writeln('<error>An assignment reindex is already running.</error>');
                return Command::FAILURE;
            }
            $output->writeln(sprintf('Reindexed %d document(s).', $count));
            return Command::SUCCESS;
        } catch (\Throwable $error) {
            $this->logger->error('Product attachment assignment reindex failed.', ['exception' => $error]);
            $output->writeln('<error>Assignment reindex did not finish. Check the application log before retrying.</error>');
            return Command::FAILURE;
        }
    }
}
