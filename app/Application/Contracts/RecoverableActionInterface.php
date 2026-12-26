<?php

declare(strict_types=1);

namespace App\Application\Contracts;

interface RecoverableActionInterface
{
    public string $actionId { get; }

    /**
     * @return array<string, string|null>
     */
    public function logContext(): array;
}
