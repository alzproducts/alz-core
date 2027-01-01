<?php

declare(strict_types=1);

namespace Tests\Fixtures\OrderRefund;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\DTOs\LinnworksRefundLineDTO;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;
use Override;
use Throwable;

final class FakeLinnworksRefunds implements LinnworksRefundClientInterface
{
    /** @var list<int> the refund ID of each request to mark one as made */
    public array $actioned = [];

    public ?Throwable $actionFailure = null;

    /** @var array<int, LinnworksRefundDTO> */
    private array $refunds = [];

    /**
     * @param list<LinnworksRefundLineDTO> $lines
     */
    public function book(int $id, string $orderId, array $lines, bool $actioned = false): void
    {
        $this->refunds[$id] = new LinnworksRefundDTO($id, new Guid($orderId), new DateTimeImmutable('2026-12-21T09:00:00+00:00'), $actioned, null, $lines);
    }

    public static function goods(int $pence, ?string $rowId = null): LinnworksRefundLineDTO
    {
        return new LinnworksRefundLineDTO(PenceAmount::fromPence($pence), false, $rowId === null ? null : new Guid($rowId));
    }

    public static function shipping(int $pence): LinnworksRefundLineDTO
    {
        return new LinnworksRefundLineDTO(PenceAmount::fromPence($pence), true, null);
    }

    #[Override]
    public function booked(): array
    {
        return \array_values(\array_filter($this->refunds, static fn(LinnworksRefundDTO $refund): bool => ! $refund->actioned));
    }

    #[Override]
    public function find(int $refundId): ?LinnworksRefundDTO
    {
        return $this->refunds[$refundId] ?? null;
    }

    #[Override]
    public function onOrder(Guid $orderId): array
    {
        return \array_values(\array_filter($this->refunds, static fn(LinnworksRefundDTO $refund): bool => $refund->orderId->value === $orderId->value));
    }

    #[Override]
    public function action(int $refundId, Guid $orderId): void
    {
        $this->actioned[] = $refundId;
        if ($this->actionFailure !== null) {
            throw $this->actionFailure;
        }

        $this->book($refundId, $orderId->value, $this->refunds[$refundId]->lines, actioned: true);
    }
}
