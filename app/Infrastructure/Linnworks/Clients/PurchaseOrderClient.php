<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\PurchaseOrderClientInterface;
use App\Application\Linnworks\Enums\PurchaseOrderDepth;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderAdditionalCost;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderCore;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderDeliveredRecord;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderExtendedProperty;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderFull;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderHeader;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderNote;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\PaginatedList;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Requests\GetPurchaseOrdersWithStockItemsRequest;
use App\Infrastructure\Linnworks\Responses\PurchaseOrder\PurchaseOrderAdditionalCostResponse;
use App\Infrastructure\Linnworks\Responses\PurchaseOrder\PurchaseOrderCoreResponse;
use App\Infrastructure\Linnworks\Responses\PurchaseOrder\PurchaseOrderDeliveredRecordResponse;
use App\Infrastructure\Linnworks\Responses\PurchaseOrder\PurchaseOrderExtendedPropertyResponse;
use App\Infrastructure\Linnworks\Responses\PurchaseOrder\PurchaseOrderHeaderResponse;
use App\Infrastructure\Linnworks\Responses\PurchaseOrder\PurchaseOrderNoteResponse;
use App\Infrastructure\Linnworks\Support\LinnworksResponseParserTrait;
use JsonException;

final readonly class PurchaseOrderClient implements PurchaseOrderClientInterface
{
    use LinnworksResponseParserTrait;

    public function __construct(
        private LinnworksTransportInterface $transport,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return ($depth is PurchaseOrderDepth::Header ? PurchaseOrderHeader : ($depth is PurchaseOrderDepth::Core ? PurchaseOrderCore : PurchaseOrderFull))
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getPurchaseOrder(Guid $purchaseId, PurchaseOrderDepth $depth): PurchaseOrderHeader|PurchaseOrderCore|PurchaseOrderFull
    {
        return match ($depth) {
            PurchaseOrderDepth::Header => $this->buildHeader($purchaseId),
            PurchaseOrderDepth::Core => $this->buildCore($purchaseId),
            PurchaseOrderDepth::Full => $this->buildFull($purchaseId),
        };
    }

    /**
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function buildHeader(Guid $purchaseId): PurchaseOrderHeader
    {
        $response = $this->transport->postFormParams(
            endpoint: '/api/PurchaseOrder/Get_PurchaseOrder',
            params: ['pkPurchaseId' => $purchaseId->value],
        );

        /** @var array<string, mixed>|null $data */
        $data = $response->json();

        if ($data === null) {
            throw new ResourceNotFoundException(self::SERVICE_NAME, 'PurchaseOrder', $purchaseId->value);
        }

        /** @var array<string, mixed> $headerData */
        $headerData = $data['PurchaseOrderHeader'] ?? $data;

        /** @var PurchaseOrderHeader */
        return self::parseSingleToDomain($headerData, PurchaseOrderHeaderResponse::class);
    }

    /**
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function buildCore(Guid $purchaseId): PurchaseOrderCore
    {
        /** @var PurchaseOrderCore */
        return self::parseSingleToDomain(
            $this->fetchRawPurchaseOrder($purchaseId),
            PurchaseOrderCoreResponse::class,
        );
    }

    /**
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function buildFull(Guid $purchaseId): PurchaseOrderFull
    {
        $data = $this->fetchRawPurchaseOrder($purchaseId);

        /** @var PurchaseOrderCore */
        $core = self::parseSingleToDomain($data, PurchaseOrderCoreResponse::class);

        return new PurchaseOrderFull(
            core: $core,
            additionalCosts: $this->parseAdditionalCosts($data),
            deliveredRecords: $this->parseDeliveredRecords($data),
            notes: $this->getPurchaseOrderNotes($purchaseId),
            extendedProperties: $this->getPurchaseOrderExtendedProperties($purchaseId),
        );
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function fetchRawPurchaseOrder(Guid $purchaseId): array
    {
        $response = $this->transport->postFormParams(
            endpoint: '/api/PurchaseOrder/Get_PurchaseOrder',
            params: ['pkPurchaseId' => $purchaseId->value],
        );

        $data = $response->json();

        if ($data === null || ! \is_array($data)) {
            throw new ResourceNotFoundException(self::SERVICE_NAME, 'PurchaseOrder', $purchaseId->value);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<PurchaseOrderAdditionalCost>
     *
     * @throws InvalidApiResponseException
     */
    private function parseAdditionalCosts(array $data): array
    {
        if (! isset($data['AdditionalCosts']) || ! \is_array($data['AdditionalCosts'])) {
            return [];
        }

        /** @var list<PurchaseOrderAdditionalCost> */
        return self::parseDirectArrayToDomain($data['AdditionalCosts'], PurchaseOrderAdditionalCostResponse::class);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<PurchaseOrderDeliveredRecord>
     *
     * @throws InvalidApiResponseException
     */
    private function parseDeliveredRecords(array $data): array
    {
        if (! isset($data['DeliveredRecords']) || ! \is_array($data['DeliveredRecords'])) {
            return [];
        }

        /** @var list<PurchaseOrderDeliveredRecord> */
        return self::parseDirectArrayToDomain($data['DeliveredRecords'], PurchaseOrderDeliveredRecordResponse::class);
    }

    /**
     * {@inheritDoc}
     *
     * @return PaginatedList<PurchaseOrderHeader>
     *
     * @throws JsonException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function searchPurchaseOrders(array $searchParams): PaginatedList
    {
        $response = $this->transport->postFormParams(
            endpoint: '/api/PurchaseOrder/Search_PurchaseOrders',
            params: ['searchParameter' => \json_encode($searchParams, JSON_THROW_ON_ERROR)],
        );

        $data = self::validateArrayResponse(
            $response->json(),
            'Search_PurchaseOrders returned non-array response',
        );

        /** @var list<array<string, mixed>> $results */
        $results = $data['Result'] ?? [];
        /** @var int $totalRecords */
        $totalRecords = $data['TotalNumberOfRecords'] ?? 0;
        /** @var int $currentPage */
        $currentPage = $data['CurrentPageNumber'] ?? 1;
        /** @var int $perPage */
        $perPage = $data['EntriesPerPage'] ?? 50;

        /** @var list<PurchaseOrderHeader> $headers */
        $headers = self::parseDirectArrayToDomain($results, PurchaseOrderHeaderResponse::class);

        return PaginatedList::fromPage(
            items: $headers,
            total: $totalRecords,
            perPage: $perPage,
            currentPage: $currentPage,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @return list<PurchaseOrderExtendedProperty>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getPurchaseOrderExtendedProperties(Guid $purchaseId): array
    {
        $response = $this->transport->post(
            endpoint: '/api/PurchaseOrder/Get_PurchaseOrderExtendedProperty',
            data: ['PurchaseId' => $purchaseId->value],
        );

        /** @var list<PurchaseOrderExtendedProperty> */
        return self::parseWrappedArrayToDomain(
            $response->json(),
            PurchaseOrderExtendedPropertyResponse::class,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @return list<PurchaseOrderNote>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getPurchaseOrderNotes(Guid $purchaseId): array
    {
        $response = $this->transport->postFormParams(
            endpoint: '/api/PurchaseOrder/Get_PurchaseOrderNote',
            params: ['pkPurchaseId' => $purchaseId->value],
        );

        $data = $response->json();

        if ($data === null) {
            return [];
        }

        /** @var list<PurchaseOrderNote> */
        return self::parseDirectArrayToDomain($data, PurchaseOrderNoteResponse::class);
    }

    /**
     * {@inheritDoc}
     *
     * @throws JsonException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getPurchaseOrdersWithStockItems(Guid $stockItemId, array $locationIds): array
    {
        $request = GetPurchaseOrdersWithStockItemsRequest::fromResolved($stockItemId, $locationIds);

        $response = $this->transport->postFormParams(
            endpoint: '/api/PurchaseOrder/GetPurchaseOrdersWithStockItems',
            params: ['purchaseOrder' => \json_encode($request->toArray(), JSON_THROW_ON_ERROR)],
        );

        /** @var list<string> $rawIds */
        $rawIds = self::validateArrayResponse(
            $response->json(),
            'GetPurchaseOrdersWithStockItems returned non-array response',
        );

        return \array_map(
            static fn(string $id): Guid => Guid::fromTrusted($id),
            $rawIds,
        );
    }
}
