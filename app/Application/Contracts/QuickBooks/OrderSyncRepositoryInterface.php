<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\Enums\ClaimedWrite;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncFailureDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncPostedDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface OrderSyncRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function claim(string $realmId, int $reference, int $orderExternalId, OrderSyncClaimRulesDTO $rules): ?OrderSyncClaimDTO;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function recordSynced(string $orderSyncId, string $claimToken, OrderSyncPostedDTO $posted): ClaimedWrite;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function recordFailed(string $orderSyncId, string $claimToken, OrderSyncFailureDTO $failure): ClaimedWrite;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function release(string $orderSyncId, string $claimToken): ClaimedWrite;
}
