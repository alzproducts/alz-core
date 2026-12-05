<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncFailureDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncPostedDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * Per-realm sync state for one order reference, claimed under a 15-minute lease.
 * Record and release calls change the row only while the caller's claim token still matches; they
 * return false, with nothing written, when it does not.
 *
 * The row is unique per (realm, reference): not reference alone, because mappings are company-scoped
 * and a newly connected company would see another's rows as synced; not `external_id`, because an
 * edited order gets a new one under the same reference and would post twice. A `synced` row is final:
 * an edited order keeps its first document, never updated or voided, and a later trigger reports
 * `already_synced`.
 *
 * A post can reach QBO and go unrecorded (a whole-batch timeout, or a worker dying between the call and
 * the record): the row holds `outcome_unknown` or stays `processing` until its lease expires. A later
 * run's DocNumber lookup records a document it finds as `synced`, but can still post a second one if QBO
 * does not show the first yet (about 120 s to settle) or the first was renumbered or deleted.
 */
interface OrderSyncRepositoryInterface
{
    /**
     * Claims a `pending` row, a `processing` row whose lease has expired, or a `failed` row when
     * `forceRetry` is set, creating the row when the reference has none. With `refuseUnknownOutcome`
     * set it claims no row whose stored reason is `outcome_unknown`, in any state. The stored reason
     * stays on the row. Null means not claimed.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function claim(string $realmId, int $reference, int $orderExternalId, OrderSyncClaimRulesDTO $rules): ?OrderSyncClaimDTO;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordSynced(string $orderSyncId, string $claimToken, OrderSyncPostedDTO $posted): bool;

    /**
     * Fails the row and appends its error row, both or neither. A thrown failure carries no bound value.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFailed(string $orderSyncId, string $claimToken, OrderSyncFailureDTO $failure): bool;

    /**
     * Returns the row to `failed` when it stores a failure reason, else to `pending`; attempts and reason stay.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function release(string $orderSyncId, string $claimToken): bool;
}
