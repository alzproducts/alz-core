<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\PurchaseDashboardsClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderHeader;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderItem;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Queries\AllPurchaseOrderIdsQuery;
use App\Infrastructure\Linnworks\Queries\FastPurchaseOrderIdsQuery;
use App\Infrastructure\Linnworks\Queries\PurchaseOrderHeadersBatchQuery;
use App\Infrastructure\Linnworks\Queries\PurchaseOrderIdsByDateRangeQuery;
use App\Infrastructure\Linnworks\Queries\PurchaseOrderItemsBatchQuery;
use DateTimeImmutable;

final readonly class PurchaseDashboardsClient implements PurchaseDashboardsClientInterface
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
    public function getFastSyncPurchaseOrderIds(
        DateTimeImmutable $createdSince,
        bool $includeDeliveredToday = true,
    ): array {
        /** @var list<Guid> */
        return $this->dashboardsClient->execute(
            new FastPurchaseOrderIdsQuery($createdSince, $includeDeliveredToday),
        );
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
    public function getPurchaseOrderIdsByDateRange(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        /** @var list<Guid> */
        return $this->dashboardsClient->execute(
            new PurchaseOrderIdsByDateRangeQuery($from, $to),
        );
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
    public function getAllPurchaseOrderIds(): array
    {
        /** @var list<Guid> */
        return $this->dashboardsClient->execute(new AllPurchaseOrderIdsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return array<string, array{header: PurchaseOrderHeader, noteCount: int}>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getPurchaseOrderHeadersBatch(array $purchaseIds): array
    {
        /** @var array<string, array{header: PurchaseOrderHeader, noteCount: int}> */
        return $this->dashboardsClient->execute(
            new PurchaseOrderHeadersBatchQuery($purchaseIds),
        );
    }

    /**
     * {@inheritDoc}
     *
     * @return array<string, list<PurchaseOrderItem>>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getPurchaseOrderItemsBatch(array $purchaseIds): array
    {
        /** @var array<string, list<PurchaseOrderItem>> */
        return $this->dashboardsClient->execute(
            new PurchaseOrderItemsBatchQuery($purchaseIds),
        );
    }
}
