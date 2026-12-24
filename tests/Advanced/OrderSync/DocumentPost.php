<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

/**
 * One document of a batch create: what went wrong with it, and the copy QuickBooks got.
 */
final readonly class DocumentPost
{
    public function __construct(
        public ?WorkerFailure $failure,
        public ?SentDocument $sent,
    ) {}
}
