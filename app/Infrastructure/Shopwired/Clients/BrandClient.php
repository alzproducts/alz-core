<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Domain\Catalog\Brand\ValueObjects\Brand as DomainBrand;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Responses\BrandResponse;
use App\Infrastructure\Shopwired\ShopwiredPaginator;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

/**
 * @see https://shopwired.readme.io/docs/brands
 */
final readonly class BrandClient implements BrandClientInterface
{
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT_BRANDS = 'brands';

    /**
     * @var list<string>
     */
    private const array DEFAULT_EMBEDS = ['custom_fields'];

    /**
     * @var list<string>
     */
    private const array DEFAULT_FIELDS = [
        'id',
        'createdAt',
        'title',
        'description',
        'slug',
        'url',
        'active',
        'featured',
        'sortOrder',
        'metaTitle',
        'metaKeywords',
        'metaDescription',
        'image',
        'customFields',
    ];

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * @return list<DomainBrand>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function listAllBrands(): array
    {
        $params = ShopwiredQueryParams::forBulkFetch()
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        return ShopwiredPaginator::fetchAll(
            params: $params,
            fetchPage: fn(ShopwiredQueryParams $p): array => $this->fetchBrandPage($p),
        );
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getBrandById(int $id): DomainBrand
    {
        $params = (new ShopwiredQueryParams())
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        $response = $this->transport->get(self::ENDPOINT_BRANDS . '/' . $id, $params->toArray());

        /** @var DomainBrand */
        return self::parseSingleToDomain($response->json(), BrandResponse::class);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getBrandCount(): int
    {
        $response = $this->transport->get(self::ENDPOINT_BRANDS . '/count');

        return self::parseCountResponse($response->json());
    }

    /**
     * @return list<DomainBrand>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function fetchBrandPage(ShopwiredQueryParams $params): array
    {
        $response = $this->transport->get(
            self::ENDPOINT_BRANDS,
            $params->toArray(),
        );

        /** @var list<DomainBrand> */
        return self::parseArrayToDomain($response->json(), BrandResponse::class);
    }
}
