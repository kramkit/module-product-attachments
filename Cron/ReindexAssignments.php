<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Cron;

use KramKit\ProductAttachments\Model\Assignment\RuleIndexer;

class ReindexAssignments
{
    public function __construct(private readonly RuleIndexer $indexer)
    {
    }

    public function execute(): void
    {
        $this->indexer->run();
    }
}
