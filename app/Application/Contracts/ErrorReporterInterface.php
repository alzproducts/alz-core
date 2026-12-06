<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use Throwable;

interface ErrorReporterInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function report(Throwable $exception, array $context = []): void;
}
