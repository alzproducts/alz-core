<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\CustomFieldClientInterface;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Responses\CustomFieldDefinitionResponse;
use App\Infrastructure\Shopwired\ShopwiredPaginator;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

/**
 * @see https://shopwired.readme.io/reference/listcustomfields
 */
final readonly class CustomFieldClient implements CustomFieldClientInterface
{
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT = 'custom-fields';

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * @return list<CustomFieldDefinition>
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

        /** @var list<CustomFieldDefinition> $definitions */
        $definitions = ShopwiredPaginator::fetchAll(
            params: $params,
            fetchPage: fn(ShopwiredQueryParams $p): array => $this->fetchPage($p),
        );

        if ($definitions === []) {
            throw new InvalidApiResponseException(
                serviceName: 'Shopwired',
                message: 'Custom fields endpoint returned zero definitions. API may have changed.',
            );
        }

        return $definitions;
    }

    /**
     * @return list<CustomFieldDefinition>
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

        /** @var list<CustomFieldDefinition> */
        return self::parseArrayToDomain($response->json(), CustomFieldDefinitionResponse::class);
    }
}
