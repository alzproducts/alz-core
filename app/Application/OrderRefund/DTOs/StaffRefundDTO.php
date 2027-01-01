<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\OrderRefund\ValueObjects\RefundTag;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class StaffRefundDTO
{
    /**
     * @param list<RefundStep> $stepsDone
     */
    public function __construct(
        public string $id,
        public RefundTag $tag,
        public Guid $linnworksOrderId,
        public RefundOrderDTO $order,
        public PenceAmount $amount,
        public RefundState $state,
        public ?int $shopwiredRefundId,
        public DateTimeImmutable $queuedAt,
        public ?DateTimeImmutable $sendingAt,
        public int $looks,
        public ?DateTimeImmutable $nextLookAt,
        public array $stepsDone,
    ) {}

    public function has(RefundStep $step): bool
    {
        return \in_array($step, $this->stepsDone, true);
    }
}
