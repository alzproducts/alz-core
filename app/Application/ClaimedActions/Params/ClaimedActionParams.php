<?php

declare(strict_types=1);

namespace App\Application\ClaimedActions\Params;

use App\Application\Contracts\ClaimedActionRepositoryInterface;
use App\Application\Contracts\RecoverableActionInterface;
use Closure;

final readonly class ClaimedActionParams
{
    /**
     * @param ClaimedActionRepositoryInterface<RecoverableActionInterface> $repository
     * @param string $label Names the pipeline in log messages, such as "Lead conversion"
     * @param array<string, string> $logContext
     * @param (Closure(string): void)|null $onFailed Given the cause, once the action has ended failed
     */
    public function __construct(
        public ClaimedActionRepositoryInterface $repository,
        public string $actionId,
        public string $label,
        public array $logContext,
        public ?Closure $onFailed = null,
    ) {}
}
