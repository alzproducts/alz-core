<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Inventory\DTOs\StockLevelDeltaBatchDTO;
use App\Application\Linnworks\DTOs\ArchivedStockItemDTO;
use App\Application\Linnworks\DTOs\ArchivedStockItemFlagsDTO;
use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
use App\Application\Linnworks\DTOs\ModifiedStockItemsPageDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Queries\ArchivedStockItemsFullQuery;
use App\Infrastructure\Linnworks\Queries\ArchivedStockItemsQuery;
use App\Infrastructure\Linnworks\Queries\ChannelSkuLinksQuery;
use App\Infrastructure\Linnworks\Queries\CompositeDefinitionsQuery;
use App\Infrastructure\Linnworks\Queries\CompositeStockItemFlagsQuery;
use App\Infrastructure\Linnworks\Queries\DeltaStockLevelQuery;
use App\Infrastructure\Linnworks\Queries\FullStockLevelQuery;
use App\Infrastructure\Linnworks\Queries\ModifiedStockItemQuery;
use DateTimeImmutable;

final readonly class StockDashboardsClient implements StockDashboardsClientInterface
{
    public function __construct(
        private DashboardsClient $dashboardsClient,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return list<ItemStockLevel>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getAllStockLevels(): array
    {
        /** @var list<ItemStockLevel> */
        return $this->dashboardsClient->execute(new FullStockLevelQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getStockLevelsSince(DateTimeImmutable $since): StockLevelDeltaBatchDTO
    {
        /** @var StockLevelDeltaBatchDTO */
        return $this->dashboardsClient->execute(new DeltaStockLevelQuery($since));
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getModifiedStockItemIdsSince(DateTimeImmutable $since): ModifiedStockItemsPageDTO
    {
        /** @var ModifiedStockItemsPageDTO */
        return $this->dashboardsClient->execute(new ModifiedStockItemQuery($since));
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getArchivedStockItemIds(): ArchivedStockItemFlagsDTO
    {
        /** @var ArchivedStockItemFlagsDTO */
        return $this->dashboardsClient->execute(new ArchivedStockItemsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return list<ArchivedStockItemDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getArchivedStockItemsFull(): array
    {
        /** @var list<ArchivedStockItemDTO> */
        return $this->dashboardsClient->execute(new ArchivedStockItemsFullQuery());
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
    public function getCompositeStockItemIds(): array
    {
        /** @var list<Guid> */
        return $this->dashboardsClient->execute(new CompositeStockItemFlagsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return list<CompositeDefinitionDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getCompositeDefinitions(): array
    {
        /** @var list<CompositeDefinitionDTO> */
        return $this->dashboardsClient->execute(new CompositeDefinitionsQuery());
    }

    /**
     * {@inheritDoc}
     *
     * @return list<ChannelSkuLinkDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getChannelSkuLinks(): array
    {
        /** @var list<ChannelSkuLinkDTO> */
        return $this->dashboardsClient->execute(new ChannelSkuLinksQuery());
    }
}
