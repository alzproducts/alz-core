<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Inventory\DTOs\StockLevelDeltaDTO;
use App\Application\Linnworks\DTOs\ArchivedStockItemDTO;
use App\Application\Linnworks\DTOs\ArchivedStockItemFlagsDTO;
use App\Application\Linnworks\DTOs\ModifiedStockItemDTO;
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
     * @return list<StockLevelDeltaDTO>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getStockLevelsSince(DateTimeImmutable $since): array;

    /**
     * @return list<ModifiedStockItemDTO>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getModifiedStockItemIdsSince(DateTimeImmutable $since): array;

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
}
