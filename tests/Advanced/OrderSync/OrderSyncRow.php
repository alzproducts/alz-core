<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncPostedDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncStateDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRowStatus;
use App\Application\QuickBooks\OrderSync\Enums\SyncReasonCode;
use DateTimeImmutable;

/**
 * One row of quickbooks.order_syncs, with the claim, release and write rules of EloquentOrderSyncRepository's SQL.
 */
final class OrderSyncRow
{
    private OrderSyncRowStatus $status = OrderSyncRowStatus::Pending;

    private int $attempts = 0;

    private ?string $claimToken = null;

    private ?DateTimeImmutable $leaseExpiresAt = null;

    private ?SyncReasonCode $lastErrorCode = null;

    private ?OrderSyncPostedDTO $posted = null;

    public function __construct(private readonly string $id) {}

    public function claimable(OrderSyncClaimRulesDTO $rules, DateTimeImmutable $now): bool
    {
        if ($rules->refuseUnknownOutcome && $this->lastErrorCode === SyncReasonCode::OutcomeUnknown) {
            return false;
        }

        return match ($this->status) {
            OrderSyncRowStatus::Pending => true,
            OrderSyncRowStatus::Processing => ! $this->leaseLive($now),
            OrderSyncRowStatus::Failed => $rules->forceRetry || ($rules->retryItemMissing && $this->lastErrorCode === SyncReasonCode::ItemMissing),
            OrderSyncRowStatus::Synced => false,
        };
    }

    public function claim(string $token, DateTimeImmutable $leaseExpiresAt): OrderSyncClaimDTO
    {
        $this->status = OrderSyncRowStatus::Processing;
        $this->attempts++;
        $this->claimToken = $token;
        $this->leaseExpiresAt = $leaseExpiresAt;

        return new OrderSyncClaimDTO($this->id, $token, $this->attempts, $leaseExpiresAt, $this->lastErrorCode);
    }

    public function claimedWith(string $token): bool
    {
        return $this->status === OrderSyncRowStatus::Processing && $this->claimToken === $token;
    }

    public function recordSynced(OrderSyncPostedDTO $posted): void
    {
        $this->endClaim(OrderSyncRowStatus::Synced);
        $this->posted = $posted;
    }

    public function recordFailed(SyncReasonCode $code): void
    {
        $this->endClaim(OrderSyncRowStatus::Failed);
        $this->lastErrorCode = $code;
    }

    public function release(): void
    {
        $this->endClaim($this->lastErrorCode === null ? OrderSyncRowStatus::Pending : OrderSyncRowStatus::Failed);
    }

    public function state(DateTimeImmutable $now): OrderSyncStateDTO
    {
        return new OrderSyncStateDTO(
            $this->status,
            $this->status === OrderSyncRowStatus::Processing && $this->leaseLive($now),
            $this->posted?->docType,
            $this->posted?->qboDocNumber,
            $this->posted?->qboTxnId,
            $this->lastErrorCode,
        );
    }

    private function leaseLive(DateTimeImmutable $now): bool
    {
        return $this->leaseExpiresAt !== null && $this->leaseExpiresAt > $now;
    }

    private function endClaim(OrderSyncRowStatus $status): void
    {
        $this->status = $status;
        $this->claimToken = null;
        $this->leaseExpiresAt = null;
    }
}
