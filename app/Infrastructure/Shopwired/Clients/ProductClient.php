<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\Responses\ProductResponse;
use App\Infrastructure\Shopwired\RetryStrategy;
use App\Infrastructure\Shopwired\ShopwiredPaginator;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;
use Generator;
use stdClass;

/**
 * @see https://shopwired.readme.io/reference/listproducts
 */
final readonly class ProductClient implements ProductClientInterface
{
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT_PRODUCTS = 'products';

    /**
     * @var list<string>
     */
    private const array DEFAULT_EMBEDS = ['variations', 'images', 'categories', 'custom_fields', 'vat_relief', 'filters'];

    /**
     * @var list<string>
     */
    private const array DEFAULT_FIELDS = [
        'id',
        'sku',
        'gtin',
        'title',
        'description',
        'slug',
        'url',
        'price',
        'costPrice',
        'salePrice',
        'comparePrice',
        'stock',
        'sortOrder',
        'active',
        'vatExclusive',
        'weight',
        'metaTitle',
        'metaDescription',
        'createdAt',
        'updatedAt',
    ];

    /**
     * @var list<string>
     */
    private const array ID_ONLY_FIELDS = ['id'];

    public function __construct(
        private ShopwiredTransportInterface $transport,
        private ProductDomainFactory $factory,
    ) {}

    /**
     * @return list<Product>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function listAllProducts(): array
    {
        $params = ShopwiredQueryParams::forBulkFetch()
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        return ShopwiredPaginator::fetchAll(
            params: $params,
            fetchPage: fn(ShopwiredQueryParams $p): array => $this->fetchProductPage($p),
            knownTotal: $this->getProductCount(),
        );
    }

    /**
     * @return Generator<int, list<Product>, mixed, void>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function iterateProductBatches(): Generator
    {
        $params = ShopwiredQueryParams::forBulkFetch()
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        yield from ShopwiredPaginator::pages(
            params: $params,
            fetchPage: fn(ShopwiredQueryParams $p): array => $this->fetchProductPage($p),
            knownTotal: $this->getProductCount(),
        );
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getProductById(int $id, bool $retry = true, bool $urgent = false): Product
    {
        $params = (new ShopwiredQueryParams())
            ->withEmbeds(self::DEFAULT_EMBEDS)
            ->withFields(self::DEFAULT_FIELDS);

        $response = $this->transport->get(
            self::ENDPOINT_PRODUCTS . '/' . $id,
            $params->toArray(),
            retry: $retry,
            strategy: $urgent ? RetryStrategy::Urgent : RetryStrategy::Background,
        );

        /** @var ProductResponse $dto */
        $dto = self::parseSingleResponse($response->json(), ProductResponse::class);

        return $this->factory->fromResponse($dto);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function getProductCount(): int
    {
        $response = $this->transport->get(self::ENDPOINT_PRODUCTS . '/count');

        return self::parseCountResponse($response->json());
    }

    /**
     * @return list<int>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getAllProductIds(): array
    {
        $params = ShopwiredQueryParams::forBulkFetch()
            ->withFields(self::ID_ONLY_FIELDS);

        $allIds = [];
        $currentParams = $params;

        do {
            $response = $this->transport->get(
                self::ENDPOINT_PRODUCTS,
                $currentParams->toArray(),
            );

            $pageIds = self::parseProductIds($response->object());
            $allIds = [...$allIds, ...$pageIds];

            if (\count($pageIds) < $currentParams->getCount()) {
                break;
            }

            $currentParams = $currentParams->nextPage();
        } while (true);

        return $allIds;
    }

    /**
     * @param mixed $data a page decoded with objects as objects, so that `{}` is not read as an empty list
     *
     * @return list<int>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseProductIds(mixed $data): array
    {
        if (! \is_array($data)) {
            self::logParsingFailure('Expected a list of products', $data);

            throw new InvalidApiResponseException(self::SERVICE_NAME, 'Expected a list of products');
        }

        $ids = [];
        foreach ($data as $item) {
            if (! $item instanceof stdClass || ! \is_int($item->id ?? null)) {
                self::logParsingFailure('Expected an integer id on every product', $item);

                throw new InvalidApiResponseException(self::SERVICE_NAME, 'Expected an integer id on every product');
            }

            $ids[] = $item->id;
        }

        return $ids;
    }

    /**
     * @return list<Product>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function fetchProductPage(ShopwiredQueryParams $params): array
    {
        $response = $this->transport->get(
            self::ENDPOINT_PRODUCTS,
            $params->toArray(),
        );

        $dtos = self::parseArrayResponse($response->json(), ProductResponse::class);

        $products = [];
        foreach ($dtos as $dto) {
            /** @var ProductResponse $dto */
            $products[] = $this->factory->fromResponse($dto);
        }

        return $products;
    }
}
