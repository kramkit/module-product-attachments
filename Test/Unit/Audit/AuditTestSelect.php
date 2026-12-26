<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Audit;

class AuditTestSelect
{
    public array $calls = [];

    public function __call(string $method, array $arguments): self
    {
        $this->calls[] = [$method, $arguments];
        return $this;
    }
}
