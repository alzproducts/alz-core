<?php

declare(strict_types=1);

namespace App\Application\ClaimedActions\DTOs;

use Closure;

final readonly class FinishedWorkDTO
{
    /**
     * @param string|null $externalId The vendor's id for what the work created, stored on the action
     * @param (Closure(): void)|null $onCompleted Runs once the action is completed, so not when another worker took the claim
     */
    public function __construct(
        public ?string $externalId = null,
        public ?Closure $onCompleted = null,
    ) {}
}
