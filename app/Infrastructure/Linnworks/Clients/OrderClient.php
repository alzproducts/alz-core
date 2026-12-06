<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\OrderClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Linnworks\ValueObjects\LinnworksOrder;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Responses\GetOrdersApiResponse;
use App\Infrastructure\Linnworks\Responses\OrderResponse;
use App\Infrastructure\Linnworks\Support\LinnworksResponseParserTrait;
use DateTimeImmutable;
use Generator;
use Spatie\LaravelData\Exceptions\CannotCreateData;

final readonly class OrderClient implements OrderClientInterface
{
    use LinnworksResponseParserTrait;

    private const int ENTRIES_PER_PAGE = 200;

    private const int IDS_PER_CHUNK = 80;

    public function __construct(
        private LinnworksTransportInterface $transport,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return Generator<int, list<LinnworksOrder>, mixed, void>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function iterateOrders(DateTimeImmutable $fromDate): Generator
    {
        $searchToken = null;
        $page = 0;

        do {
            $apiResponse = $this->fetchPage($fromDate, $searchToken);

            $orders = self::mapOrderResponses(self::allOrderResponses($apiResponse));

            if ($orders !== []) {
                yield $page => $orders;
            }

            $searchToken = $apiResponse->nextSearchToken;
            $page++;
        } while ($searchToken !== null);
    }

    /**
     * {@inheritDoc}
     *
     * @return Generator<int, list<LinnworksOrder>, mixed, void>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function iterateOrdersByIds(array $orderIds): Generator
    {
        if ($orderIds === []) {
            return;
        }

        $chunks = \array_chunk($orderIds, self::IDS_PER_CHUNK);

        foreach ($chunks as $chunkIndex => $chunk) {
            $apiResponse = $this->fetchPageWithIds($chunk);

            $orders = self::mapOrderResponses(self::allOrderResponses($apiResponse));

            if ($orders !== []) {
                yield $chunkIndex => $orders;
            }
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getOrderById(Guid $orderId): LinnworksOrder
    {
        $apiResponse = $this->fetchPageWithId($orderId);

        $allOrders = self::allOrderResponses($apiResponse);

        if ($allOrders === []) {
            throw new ResourceNotFoundException(self::SERVICE_NAME, 'Order', $orderId->value);
        }

        return $allOrders[0]->toDomain();
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function fetchPage(DateTimeImmutable $fromDate, ?string $searchToken): GetOrdersApiResponse
    {
        $query = [
            'fromDate' => $fromDate->format('c'),
            'entriesPerPage' => self::ENTRIES_PER_PAGE,
            'includeProcessed' => 'true',
        ];

        if ($searchToken !== null) {
            $query['searchToken'] = $searchToken;
        }

        $response = $this->transport->get('/v2/orders', $query);

        return $this->parseGetOrdersResponse($response->json());
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function fetchPageWithId(Guid $orderId): GetOrdersApiResponse
    {
        $response = $this->transport->get('/v2/orders', [
            'id' => [$orderId->value],
            'includeProcessed' => 'true',
        ]);

        return $this->parseGetOrdersResponse($response->json());
    }

    /**
     * @return list<OrderResponse>
     */
    private static function allOrderResponses(GetOrdersApiResponse $response): array
    {
        return [...($response->openOrders ?? []), ...($response->processedOrders ?? [])];
    }

    /**
     * @param list<OrderResponse> $responses
     *
     * @return list<LinnworksOrder>
     *
     * @throws InvalidApiResponseException
     */
    private static function mapOrderResponses(array $responses): array
    {
        return \array_map(
            static fn(OrderResponse $dto): LinnworksOrder => $dto->toDomain(),
            $responses,
        );
    }

    /**
     * @param list<Guid> $ids
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function fetchPageWithIds(array $ids): GetOrdersApiResponse
    {
        $response = $this->transport->get('/v2/orders', [
            'id' => \array_map(static fn(Guid $g): string => $g->value, $ids),
            'entriesPerPage' => self::IDS_PER_CHUNK,
            'includeProcessed' => 'true',
        ]);

        return $this->parseGetOrdersResponse($response->json());
    }

    /**
     * @throws InvalidApiResponseException
     */
    private function parseGetOrdersResponse(mixed $data): GetOrdersApiResponse
    {
        if ($data === null || !\is_array($data)) {
            self::logParsingFailure('Expected object response for GetOrders', $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'Expected object response for GetOrders',
            );
        }

        try {
            return GetOrdersApiResponse::from($data);
        } catch (CannotCreateData $e) {
            self::logParsingFailure($e->getMessage(), $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'API returned invalid order data structure',
                previous: $e,
            );
        }
    }
}
