<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Resolvers;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncStateDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRowStatus;
use App\Application\QuickBooks\OrderSync\Enums\SyncReasonCode;
use App\Application\QuickBooks\OrderSync\Results\OrderEligibilityResult;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;

final class OrderEligibilityResolver
{
    /**
     * @param OrderSyncStateDTO|null    $state
     * @param OrderLifecycleStatus|null $orderStatus
     */
    public static function resolve(?OrderSyncStateDTO $state, ?OrderLifecycleStatus $orderStatus, OrderSyncClaimRulesDTO $rules): OrderEligibilityResult
    {
        return match (true) {
            $state?->status === OrderSyncRowStatus::Synced => OrderEligibilityResult::alreadySynced(),
            $orderStatus === OrderLifecycleStatus::Cancelled => OrderEligibilityResult::refused(SyncReasonCode::Cancelled),
            $orderStatus === null => OrderEligibilityResult::refused(SyncReasonCode::OrderNotFound),
            $state?->status === OrderSyncRowStatus::Failed && !self::retriesFailure($state, $rules) => OrderEligibilityResult::refused(SyncReasonCode::PreviouslyFailed),
            $state?->status === OrderSyncRowStatus::Processing && $state->leaseLive => OrderEligibilityResult::refused(SyncReasonCode::InProgress),
            default => OrderEligibilityResult::claimable(),
        };
    }

    private static function retriesFailure(OrderSyncStateDTO $state, OrderSyncClaimRulesDTO $rules): bool
    {
        return $rules->forceRetry || ($rules->retryItemMissing && $state->lastErrorCode === SyncReasonCode::ItemMissing);
    }
}
