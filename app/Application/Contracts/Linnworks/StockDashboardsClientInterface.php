<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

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
use DateTimeImmutable;

interface StockDashboardsClientInterface
{
    /**
     * @return list<ItemStockLevel>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getAllStockLevels(): array;

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getStockLevelsSince(DateTimeImmutable $since): StockLevelDeltaBatchDTO;

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getModifiedStockItemIdsSince(DateTimeImmutable $since): ModifiedStockItemsPageDTO;

    /**
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getArchivedStockItemIds(): ArchivedStockItemFlagsDTO;

    /**
     * @return list<ArchivedStockItemDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getArchivedStockItemsFull(): array;

    /**
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getCompositeStockItemIds(): array;

    /**
     * Every pack and component pair, with the units of the component in one pack.
     *
     * @return list<CompositeDefinitionDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getCompositeDefinitions(): array;

    /**
     * Every channel SKU on every sales channel, with the stock item it is linked to, if any.
     *
     * @return list<ChannelSkuLinkDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getChannelSkuLinks(): array;
}
