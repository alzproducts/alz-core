<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\Enums\ClaimedWrite;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncStateDTO;
use Closure;

final class InMemoryOrderSyncTable
{
    public const int LEASE_SECONDS = 900;

    /** @var array<int, OrderSyncRow> by reference */
    private array $rows = [];

    private int $claims = 0;

    public function __construct(private readonly SimulatedClock $clock) {}

    public function claim(int $reference, OrderSyncClaimRulesDTO $rules): ?OrderSyncClaimDTO
    {
        $row = $this->rows[$reference] ??= new OrderSyncRow((string) $reference);

        return $row->claimable($rules, $this->clock->now())
            ? $row->claim('token-' . ++$this->claims, $this->clock->in(self::LEASE_SECONDS))
            : null;
    }

    /**
     * @param-immediately-invoked-callable $write
     *
     * @param Closure(OrderSyncRow): void $write
     */
    public function writeClaimed(string $orderSyncId, string $claimToken, Closure $write): ClaimedWrite
    {
        $row = $this->rows[(int) $orderSyncId] ?? null;
        if ($row?->claimedWith($claimToken) !== true) {
            return ClaimedWrite::ClaimLost;
        }

        $write($row);

        return ClaimedWrite::Written;
    }

    /**
     * @param list<int> $references
     *
     * @return array<int, OrderSyncStateDTO>
     */
    public function states(array $references): array
    {
        return \array_map(
            fn(OrderSyncRow $row): OrderSyncStateDTO => $row->state($this->clock->now()),
            \array_intersect_key($this->rows, \array_flip($references)),
        );
    }
}
