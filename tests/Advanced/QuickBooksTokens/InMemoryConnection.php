<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use App\Application\Contracts\QuickBooks\QuickBooksConnectionRepositoryInterface;
use App\Application\QuickBooks\Results\QuickBooksConnectionDTO;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;

final class InMemoryConnection implements QuickBooksConnectionRepositoryInterface
{
    public private(set) ?QuickBooksConnectionDTO $stored = null;

    public function __construct(private readonly RunningCalls $calls) {}

    public function find(): ?QuickBooksConnectionDTO
    {
        return $this->stored;
    }

    public function save(QuickBooksConnectionDTO $connection): void
    {
        $this->failWhenAsked('upsert');
        $this->stored = $connection;
    }

    public function delete(): void
    {
        $this->failWhenAsked('delete');
        $this->stored = null;
    }

    private function failWhenAsked(string $operation): void
    {
        if ($this->calls->current()->meets(StepFault::ConnectionNotStored)) {
            throw new DatabaseOperationFailedException($operation, 'quickbooks_connections');
        }
    }
}
