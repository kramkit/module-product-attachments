<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Console\Command;

use KramKit\ProductAttachments\Model\Assignment\Coverage;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CoverageCommand extends Command
{
    public function __construct(
        private readonly Coverage $coverage,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct('kramkit:attachments:assignments:coverage');
    }

    protected function configure(): void
    {
        $this->setDescription('Explain exact-SKU attachment coverage and audience access.')
            ->addOption('sku', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Exact product SKU, repeatable')
            ->addOption('store-id', null, InputOption::VALUE_REQUIRED, 'Store view ID')
            ->addOption('group-id', null, InputOption::VALUE_REQUIRED, 'Customer group ID (0 for guests)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $skus = $input->getOption('sku');
        $store = filter_var($input->getOption('store-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $group = filter_var($input->getOption('group-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
        if (!$skus || count($skus) > 100 || $store === false || $group === false) {
            $this->write($output, ['error' => 'Provide 1 to 100 SKU options, a store view ID and a customer group ID.']);
            return Command::INVALID;
        }
        try {
            $day = gmdate('Y-m-d');
            $rows = $this->coverage->inspect($skus, $store, $group, $day);
            $this->write($output, ['store_id' => $store, 'group_id' => $group, 'utc_day' => $day, 'coverage' => $rows]);
            foreach ($rows as $row) {
                if (!empty($row['errors'])) {
                    return Command::FAILURE;
                }
            }
            return Command::SUCCESS;
        } catch (LocalizedException $error) {
            $this->write($output, ['error' => $error->getMessage()]);
            return Command::INVALID;
        } catch (\Throwable $error) {
            $this->logger->error('Product attachment coverage failed.', ['exception' => $error]);
            $this->write($output, ['error' => 'Coverage could not be completed. Check the application log.']);
            return Command::FAILURE;
        }
    }

    private function write(OutputInterface $output, array $result): void
    {
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
    }
}
