<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Inventory\DTOs\OverdueSkuChangeDTO;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use DateTimeImmutable;
use Override;

final class InMemorySkuChanges implements SkuChangeRepositoryInterface
{
    /** @var array<string, OverdueSkuChangeDTO> */
    private array $changes = [];

    public function __construct(private readonly FaultScript $faults) {}

    /**
     * @return array<string, SkuChangeStatus> by change id, oldest first
     */
    public function statuses(): array
    {
        return \array_map(static fn(OverdueSkuChangeDTO $change): SkuChangeStatus => $change->status, $this->changes);
    }

    #[Override]
    public function create(string $oldSku, Sku $newSku, SkuUpdateReason $reason): string
    {
        return $this->faults->during(CalledSystem::Database, 'create', function () use ($oldSku, $newSku): string {
            $id = 'change-' . (\count($this->changes) + 1);
            $this->changes[$id] = new OverdueSkuChangeDTO($id, $oldSku, $newSku->value, SkuChangeStatus::Started);

            return $id;
        });
    }

    #[Override]
    public function transition(string $id, SkuChangeStatus $from, SkuChangeStatus $to, ?string $errorMessage = null): bool
    {
        return $this->faults->during(CalledSystem::Database, "store {$to->value}", function () use ($id, $from, $to): bool {
            $change = $this->changes[$id] ?? null;
            if ($change?->status !== $from) {
                return false;
            }

            $this->changes[$id] = new OverdueSkuChangeDTO($id, $change->oldSku, $change->newSku, $to);

            return true;
        });
    }

    /**
     * Every change is old enough, because a history checks for stuck changes only after its last delivery.
     */
    #[Override]
    public function findInProgressStartedBefore(DateTimeImmutable $startedBefore): array
    {
        return $this->faults->during(CalledSystem::Database, 'find stuck changes', fn(): array => \array_values(\array_filter(
            $this->changes,
            static fn(OverdueSkuChangeDTO $change): bool => \in_array($change->status, SkuChangeStatus::inProgress(), true),
        )));
    }
}
