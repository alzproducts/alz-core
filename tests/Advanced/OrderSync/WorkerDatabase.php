<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\Contracts\QuickBooks\OrderSyncQueryRepositoryInterface;
use App\Application\Contracts\QuickBooks\OrderSyncRepositoryInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSourceQueryRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\Enums\ClaimedWrite;
use App\Application\QuickBooks\Mappings\DTOs\MappingPickDTO;
use App\Application\QuickBooks\Mappings\DTOs\ResolvedMappingRefsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CatchUpCandidateWindowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncFailureDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncPostedDTO;
use App\Application\QuickBooks\OrderSync\Enums\MappingKey;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\PaginatedList;
use Closure;
use DateTimeImmutable;
use LogicException;
use Override;

/**
 * The database as one run sees it: each call can fail, or be the last thing its worker does.
 */
final readonly class WorkerDatabase implements OrderSyncQueryRepositoryInterface, OrderSyncRepositoryInterface, OrderSyncSourceQueryRepositoryInterface, QuickBooksMappingRepositoryInterface
{
    public function __construct(
        private SimulatedWorker $worker,
        private InMemoryOrderSyncTable $table,
        private SourceOrders $orders,
    ) {}

    #[Override]
    public function claim(string $realmId, int $reference, int $orderExternalId, OrderSyncClaimRulesDTO $rules): ?OrderSyncClaimDTO
    {
        return $this->call(fn(): ?OrderSyncClaimDTO => $this->table->claim($reference, $rules));
    }

    #[Override]
    public function recordSynced(string $orderSyncId, string $claimToken, OrderSyncPostedDTO $posted): ClaimedWrite
    {
        return $this->call(fn(): ClaimedWrite => $this->table->writeClaimed(
            $orderSyncId,
            $claimToken,
            static fn(OrderSyncRow $row) => $row->recordSynced($posted),
        ));
    }

    #[Override]
    public function recordFailed(string $orderSyncId, string $claimToken, OrderSyncFailureDTO $failure): ClaimedWrite
    {
        return $this->call(fn(): ClaimedWrite => $this->table->writeClaimed(
            $orderSyncId,
            $claimToken,
            static fn(OrderSyncRow $row) => $row->recordFailed($failure->code),
        ));
    }

    #[Override]
    public function release(string $orderSyncId, string $claimToken): ClaimedWrite
    {
        return $this->call(fn(): ClaimedWrite => $this->table->writeClaimed(
            $orderSyncId,
            $claimToken,
            static fn(OrderSyncRow $row) => $row->release(),
        ));
    }

    #[Override]
    public function statesFor(string $realmId, array $references): array
    {
        return $this->call(fn(): array => $this->table->states($references));
    }

    #[Override]
    public function findByReferences(array $references): array
    {
        return $this->call(fn(): array => $this->orders->rows($references));
    }

    #[Override]
    public function resolvedRefs(string $realmId): ResolvedMappingRefsDTO
    {
        return $this->call(static fn(): ResolvedMappingRefsDTO => new ResolvedMappingRefsDTO(
            \array_fill_keys(\array_column(MappingKey::cases(), 'value'), 'ref-1'),
        ));
    }

    #[Override]
    public function paginateFailed(string $realmId, PageRequest $page): PaginatedList
    {
        throw self::unused();
    }

    #[Override]
    public function countPlacedIn(DateTimeImmutable $from, DateTimeImmutable $before): int
    {
        throw self::unused();
    }

    #[Override]
    public function referencesPlacedIn(DateTimeImmutable $from, DateTimeImmutable $before): array
    {
        throw self::unused();
    }

    #[Override]
    public function catchUpCandidates(CatchUpCandidateWindowDTO $window): array
    {
        throw self::unused();
    }

    #[Override]
    public function unresolvedKeys(string $realmId): array
    {
        throw self::unused();
    }

    #[Override]
    public function all(): array
    {
        throw self::unused();
    }

    #[Override]
    public function record(MappingPickDTO $pick): void
    {
        throw self::unused();
    }

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $effect
     *
     * @param Closure(): T $effect
     *
     * @return T
     */
    private function call(Closure $effect): mixed
    {
        $failure = $this->worker->startCall();
        if ($failure === null) {
            return $effect();
        }

        if ($failure->landsOnTime()) {
            $effect();
        }

        throw $failure->killsWorker() ? $this->worker->die() : new DatabaseOperationFailedException('order sync', $failure->value);
    }

    private static function unused(): LogicException
    {
        return new LogicException('Syncing a chunk does not call this');
    }
}
