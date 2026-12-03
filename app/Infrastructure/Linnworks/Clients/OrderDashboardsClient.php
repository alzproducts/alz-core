<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Queries\ActionedOrderRefundsQuery;
use App\Infrastructure\Linnworks\Queries\ActionedOrderReturnsQuery;
use App\Infrastructure\Linnworks\Queries\OpenOrderIdsQuery;
use App\Infrastructure\Linnworks\Queries\OrderRelationsQuery;
use App\Infrastructure\Linnworks\Queries\ProcessedOrderIdsQuery;
use DateTimeImmutable;

/**
 * Order-related queries via Linnworks Dashboards SQL API.
 *
 * Facade providing typed methods for Application layer, internally using
 * query objects for self-contained SQL construction and response mapping.
 *
 * @template-pattern Infrastructure API Client Facade
 */
final readonly class OrderDashboardsClient implements OrderDashboardsClientInterface
{
    public function __construct(
        private DashboardsClient $dashboardsClient,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException When query fails
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getProcessedOrderIdsByOrderDate(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        /** @var list<Guid> */
        return $this->dashboardsClient->execute(new ProcessedOrderIdsQuery($from, $to));
    }

    /**
     * {@inheritDoc}
     *
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException When query fails
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getOpenOrderIds(): array
    {
        /** @var list<Guid> */
        return $this->dashboardsClient->execute(new OpenOrderIdsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return list<LinnworksOrderRelationDTO>
     *
     * @throws InvalidApiResponseException When query fails or any row is malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getOrderRelations(): array
    {
        /** @var list<LinnworksOrderRelationDTO> */
        return $this->dashboardsClient->execute(new OrderRelationsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException When query fails or any row is malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getActionedRefunds(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<LinnworksOrderRefundDTO> */
        return $this->dashboardsClient->execute(new ActionedOrderRefundsQuery($from, $to));
    }

    /**
     * {@inheritDoc}
     *
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException When query fails or any row is malformed
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws AuthenticationExpiredException When credentials invalid
     * @throws ResourceNotFoundException When resource not found
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function getActionedReturns(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<LinnworksOrderReturnDTO> */
        return $this->dashboardsClient->execute(new ActionedOrderReturnsQuery($from, $to));
    }
}
