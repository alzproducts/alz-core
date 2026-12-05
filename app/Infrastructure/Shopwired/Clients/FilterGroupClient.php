<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\FilterGroupClientInterface;
use App\Domain\Catalog\Filters\ValueObjects\FilterGroupDefinition;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Responses\FilterGroupDefinitionResponse;
use App\Infrastructure\Shopwired\ShopwiredPaginator;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

final readonly class FilterGroupClient implements FilterGroupClientInterface
{
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT = 'filter-groups';

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * @return list<FilterGroupDefinition>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function listAll(): array
    {
        $params = ShopwiredQueryParams::forBulkFetch();

        /** @var list<FilterGroupDefinition> */
        return ShopwiredPaginator::fetchAll(
            params: $params,
            fetchPage: fn(ShopwiredQueryParams $p): array => $this->fetchPage($p),
        );
    }

    /**
     * @return list<FilterGroupDefinition>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function fetchPage(ShopwiredQueryParams $params): array
    {
        $response = $this->transport->get(
            self::ENDPOINT,
            $params->toArray(),
        );

        /** @var list<FilterGroupDefinition> */
        return self::parseArrayToDomain($response->json(), FilterGroupDefinitionResponse::class);
    }
}
