<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use Closure;
use Illuminate\Support\Facades\Context;
use RuntimeException;

/**
 * Puts the same fields on every log line of a run, and of the jobs it dispatches.
 */
final readonly class AddLogContext
{
    /** @param array<string, int|string> $fields */
    public function __construct(
        private array $fields,
    ) {}

    /** @throws RuntimeException */
    public function handle(object $job, Closure $next): void
    {
        Context::add($this->fields);

        $next($job);
    }
}
