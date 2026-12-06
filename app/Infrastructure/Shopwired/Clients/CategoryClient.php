<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Domain\Catalog\Category\ValueObjects\Category as DomainCategory;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Responses\CategoryResponse;
use App\Infrastructure\Shopwired\ShopwiredPaginator;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

/**
 * @see https://shopwired.readme.io/docs/categories
 */
final readonly class CategoryClient implements CategoryClientInterface
{
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT_CATEGORIES = 'categories';

    /**
     * @var list<string>
     */
    private const array DEFAULT_EMBEDS = ['parents', 'custom_fields'];

    /**
     * @var list<string>
     */
    private const array DEFAULT_FIELDS = [
        'id',
        'createdAt',
        'title',
        'description',
        'description2',
        'slug',
        'url',
        'active',
        'featured',
        'tradeOnly',
        'sortOrder',
        'metaTitle',
        'metaKeywords',
        'metaDescription',
        'metaNoIndex',
        'image',
        'parents',
        'customFields',
    ];

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * @return list<DomainCategory>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function listAllCategories(): array
    {
        $params = ShopwiredQueryParams::forBulkFetch()
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        return ShopwiredPaginator::fetchAll(
            params: $params,
            fetchPage: fn(ShopwiredQueryParams $p): array => $this->fetchCategoryPage($p),
        );
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getCategoryById(int $id): DomainCategory
    {
        $params = (new ShopwiredQueryParams())
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        $response = $this->transport->get(self::ENDPOINT_CATEGORIES . '/' . $id, $params->toArray());

        /** @var DomainCategory */
        return self::parseSingleToDomain($response->json(), CategoryResponse::class);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getCategoryCount(): int
    {
        $response = $this->transport->get(self::ENDPOINT_CATEGORIES . '/count');

        return self::parseCountResponse($response->json());
    }

    /**
     * @return list<DomainCategory>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function fetchCategoryPage(ShopwiredQueryParams $params): array
    {
        $response = $this->transport->get(
            self::ENDPOINT_CATEGORIES,
            $params->toArray(),
        );

        /** @var list<DomainCategory> */
        return self::parseArrayToDomain($response->json(), CategoryResponse::class);
    }
}
