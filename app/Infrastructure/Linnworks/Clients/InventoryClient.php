<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\Inventory\ValueObjects\Supplier;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Responses\SkuStockIdMappingResponse;
use App\Infrastructure\Linnworks\Responses\StockItemFullResponse;
use App\Infrastructure\Linnworks\Responses\StockSupplierStatResponse;
use App\Infrastructure\Linnworks\Responses\SupplierResponse;
use App\Infrastructure\Linnworks\Support\LinnworksResponseParserTrait;
use Generator;

final readonly class InventoryClient implements InventoryClientInterface
{
    use LinnworksResponseParserTrait;

    public const int STOCK_ITEM_BATCH_SIZE = 200;

    /**
     * @var list<string>
     */
    private const array DATA_REQUIREMENTS_FULL = [
        'ExtendedProperties',
        'StockLevels',
        'Pricing',
        'Supplier',
    ];

    /**
     * @var list<string>
     */
    private const array DATA_REQUIREMENTS_BY_IDS = [
        'ExtendedProperties',
        'StockLevels',
        'Supplier',
    ];

    public function __construct(
        private LinnworksTransportInterface $transport,
    ) {}

    /**
     * @param list<string> $skus
     *
     * @return list<SkuStockIdMappingResponse>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function getStockItemIdsBySkus(array $skus, bool $urgent = false): array
    {
        $response = $this->transport->post(
            endpoint: '/api/Inventory/GetStockItemIdsBySKU',
            data: ['SKUS' => $skus],
            urgent: $urgent,
        );

        /** @var list<SkuStockIdMappingResponse> */
        return self::parseWrappedArray($response->json(), SkuStockIdMappingResponse::class);
    }

    /**
     * {@inheritDoc}
     *
     * @return array<string, Guid>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function resolveStockItemIds(array $skus): array
    {
        $skuStrings = \array_map(
            static fn(Sku $sku): string => $sku->value,
            $skus,
        );

        $mappings = $this->getStockItemIdsBySkus($skuStrings);

        $result = [];

        foreach ($mappings as $mapping) {
            $result[$mapping->sku] = new Guid($mapping->stockItemId);
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function resolveStockItemId(Sku|Guid $identifier, bool $urgent = false): Guid
    {
        if ($identifier instanceof Guid) {
            return $identifier;
        }

        return $this->resolveSkuToStockItemId($identifier->value, $urgent);
    }

    /**
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function resolveSkuToStockItemId(string $sku, bool $urgent): Guid
    {
        $mappings = $this->getStockItemIdsBySkus([$sku], $urgent);

        $match = \array_find(
            $mappings,
            static fn(SkuStockIdMappingResponse $mapping): bool => $mapping->sku === $sku,
        );

        if ($match === null) {
            throw new ResourceNotFoundException(self::SERVICE_NAME, 'StockItem', $sku);
        }

        return new Guid($match->stockItemId);
    }

    /**
     * @return Generator<int, list<StockItemFull>, mixed, void>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function iterateStockItemBatches(): Generator
    {
        $pageNumber = 1;

        do {
            $batch = $this->fetchStockItemsFullPage($pageNumber, self::STOCK_ITEM_BATCH_SIZE);
            $batchCount = \count($batch);

            if ($batchCount > 0) {
                yield $pageNumber => $batch;
            }

            $pageNumber++;
        } while ($batchCount === self::STOCK_ITEM_BATCH_SIZE);
    }

    /**
     * @return list<StockItemFull>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function fetchStockItemsFullPage(int $pageNumber, int $entriesPerPage): array
    {
        $response = $this->transport->postFormParams(
            endpoint: '/api/Stock/GetStockItemsFull',
            params: [
                'dataRequirements' => self::DATA_REQUIREMENTS_FULL,
                'loadCompositeParents' => true,
                'loadVariationParents' => false,
                'entriesPerPage' => $entriesPerPage,
                'pageNumber' => $pageNumber,
            ],
        );

        /** @var list<StockItemFull> */
        return self::parseDirectArrayToDomain($response->json(), StockItemFullResponse::class);
    }

    /**
     * {@inheritDoc}
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws InvalidSkuException
     */
    public function getNewItemNumber(): Sku
    {
        $response = $this->transport->get(
            endpoint: '/api/Inventory/GetNewItemNumber',
        );

        $value = $response->json();

        if (!\is_string($value) || $value === '') {
            throw new InvalidApiResponseException(
                self::SERVICE_NAME,
                'GetNewItemNumber returned invalid response',
            );
        }

        return Sku::fromString($value);
    }

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getStockItemFull(Sku|Guid $identifier, bool $urgent = false): StockItemFull
    {
        $stockItemId = $this->resolveStockItemId($identifier, $urgent);
        $items = $this->fetchStockItemsFullByIds([$stockItemId->value], $urgent);

        if ($items === []) {
            throw new ResourceNotFoundException(
                self::SERVICE_NAME,
                'StockItem',
                $stockItemId->value,
            );
        }

        return $items[0];
    }

    /**
     * {@inheritDoc}
     *
     * @param list<Guid> $stockItemIds
     *
     * @return list<StockItemFull>
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getStockItemsFullByIds(array $stockItemIds): array
    {
        if ($stockItemIds === []) {
            return [];
        }

        return $this->fetchStockItemsFullByIds(
            \array_map(static fn(Guid $id): string => $id->value, $stockItemIds),
        );
    }

    /**
     * {@inheritDoc}
     *
     * @return list<Supplier>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getSuppliers(): array
    {
        $response = $this->transport->post(
            endpoint: '/api/Inventory/GetSuppliers',
            data: [],
        );

        /** @var list<Supplier> */
        return self::parseDirectArrayToDomain($response->json(), SupplierResponse::class);
    }

    /**
     * {@inheritDoc}
     *
     * @param list<Guid> $stockItemIds
     *
     * @return array<string, list<StockItemSupplierStat>>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getStockSupplierStatsBulk(array $stockItemIds): array
    {
        if ($stockItemIds === []) {
            return [];
        }

        $guidStrings = \array_map(
            static fn(Guid $id): string => $id->value,
            $stockItemIds,
        );

        $response = $this->transport->postJson(
            endpoint: '/api/Inventory/GetStockSupplierStatsBulk',
            data: ['inventoryItemIds' => $guidStrings],
        );

        /** @var list<StockItemSupplierStat> */
        $stats = self::parseDirectArrayToDomain($response->json(), StockSupplierStatResponse::class);

        return self::groupByGuid($stats, static fn(StockItemSupplierStat $s): string => $s->stockItemId->value);
    }

    /**
     * @param list<string> $stockItemIds
     *
     * @return list<StockItemFull>
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function fetchStockItemsFullByIds(array $stockItemIds, bool $urgent = false): array
    {
        if ($stockItemIds === []) {
            return [];
        }

        $response = $this->transport->post(
            endpoint: '/api/Stock/GetStockItemsFullByIds',
            data: [
                'StockItemIds' => $stockItemIds,
                'DataRequirements' => self::DATA_REQUIREMENTS_BY_IDS,
            ],
            urgent: $urgent,
        );

        /** @var list<StockItemFull> */
        return self::parseWrappedArrayToDomain(
            $response->json(),
            StockItemFullResponse::class,
            'StockItemsFullExtended',
        );
    }
}
