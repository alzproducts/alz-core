<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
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
use App\Infrastructure\Linnworks\Queries\OpenOrderIdsQuery;
use App\Infrastructure\Linnworks\Queries\OrderRefundHeadersQuery;
use App\Infrastructure\Linnworks\Queries\OrderRefundsQuery;
use App\Infrastructure\Linnworks\Queries\OrderRelationsQuery;
use App\Infrastructure\Linnworks\Queries\OrderReturnsQuery;
use App\Infrastructure\Linnworks\Queries\ProcessedOrderIdsQuery;
use DateTimeImmutable;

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
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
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
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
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
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getOrderRelations(): array
    {
        /** @var list<LinnworksOrderRelationDTO> */
        return $this->dashboardsClient->execute(new OrderRelationsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return list<LinnworksOrderRefundHeaderDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getRefundHeaders(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        /** @var list<LinnworksOrderRefundHeaderDTO> */
        return $this->dashboardsClient->execute(new OrderRefundHeadersQuery($from, $to));
    }

    /**
     * {@inheritDoc}
     *
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getRefunds(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        /** @var list<LinnworksOrderRefundDTO> */
        return $this->dashboardsClient->execute(new OrderRefundsQuery($from, $to));
    }

    /**
     * {@inheritDoc}
     *
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getReturns(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        /** @var list<LinnworksOrderReturnDTO> */
        return $this->dashboardsClient->execute(new OrderReturnsQuery($from, $to));
    }
}
