<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

/**
 * Contract for Linnworks order-related SQL queries.
 *
 * Uses the Dashboards/ExecuteCustomScriptQuery endpoint for direct
 * database access, enabling queries that bypass the v2 GetOrders API's
 * ~30-day fromDate limit.
 *
 * @template-pattern Application Contract Interface
 */
interface OrderDashboardsClientInterface
{
    /**
     * Retrieve all processed order IDs, optionally filtered by date range.
     *
     * When both $from and $to are provided, filters by received date.
     * When both are null, returns all processed order IDs.
     *
     * @return list<Guid> Order IDs ordered by received date ASC
     *
     * @throws InvalidApiResponseException When query fails or response malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getProcessedOrderIdsByOrderDate(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    /**
     * Retrieve all currently open (pending/unpaid) order IDs.
     *
     * Queries the Open_Order view directly — no date filter needed as the
     * open order set is small and fully replaced on each sync.
     *
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException When query fails or response malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getOpenOrderIds(): array;

    /**
     * Retrieve every order relation (merge, split, resend, exchange) Linnworks holds.
     *
     * @return list<LinnworksOrderRelationDTO>
     *
     * @throws InvalidApiResponseException When query fails or any row is malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getOrderRelations(): array;

    /**
     * Retrieve every refund header row; with both dates, only rows created or last actioned in [from, to).
     *
     * @return list<LinnworksOrderRefundHeaderDTO>
     *
     * @throws InvalidApiResponseException When query fails, any row is malformed or the result is truncated
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getRefundHeaders(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    /**
     * Retrieve every refund row of every kind, actioned or not; with both dates, only rows created or actioned in [from, to).
     *
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException When query fails or any row is malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getRefunds(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    /**
     * Retrieve every return row, actioned or not, logically deleted included; with both dates, only rows last changed in [from, to).
     *
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException When query fails or any row is malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getReturns(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;
}
