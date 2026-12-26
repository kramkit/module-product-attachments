<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Audit;

class AuditTestConnection
{
    public array $queries = [];

    public function __construct(public array $results)
    {
    }

    public function select(): AuditTestSelect
    {
        $query = new AuditTestSelect();
        $this->queries[] = $query;
        return $query;
    }

    public function fetchAll(AuditTestSelect $select): array
    {
        return array_shift($this->results) ?? [];
    }
}
