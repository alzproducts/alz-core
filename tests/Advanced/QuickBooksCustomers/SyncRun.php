<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use App\Application\QuickBooks\OrderSync\DTOs\CustomerResolutionDTO;
use App\Application\QuickBooks\OrderSync\Results\CustomerResolutionResult;

/**
 * What one sync asked for, sent and returned.
 */
final readonly class SyncRun
{
    /**
     * @param list<string> $names the orders' display names
     * @param list<string> $createdNames
     * @param CustomerResolutionResult|null $result null when a failed call ended the sync
     */
    public function __construct(
        public array $names,
        public QuickBooksCompany $atLookup,
        private array $createdNames,
        private ?CustomerResolutionResult $result,
    ) {}

    public function finished(): bool
    {
        return $this->result !== null;
    }

    public function customerIdOf(string $displayName): ?string
    {
        return $this->resolutionOf($displayName)?->match?->id;
    }

    public function resolutionOf(string $displayName): ?CustomerResolutionDTO
    {
        return $this->result?->forDisplayName($displayName);
    }

    public function createsOf(string $displayName): int
    {
        return \count(\array_filter(
            $this->createdNames,
            static fn(string $created): bool => NameHolder::folded($created) === NameHolder::folded($displayName),
        ));
    }
}
