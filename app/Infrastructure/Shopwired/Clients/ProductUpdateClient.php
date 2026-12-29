<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Clients\Traits\MergesCustomFieldsTrait;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\RetryStrategy;

final readonly class ProductUpdateClient implements ProductUpdateClientInterface
{
    use MergesCustomFieldsTrait;
    private const string ENDPOINT_PRODUCTS = 'products';

    private const RetryStrategy RETRIES_THAT_FIT_THE_JOB_TIMEOUT = RetryStrategy::Urgent;

    public function __construct(
        private ShopwiredTransportInterface $transport,
        private ProductClientInterface $productClient,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function updateCustomFields(int $productId, array $customFields): void
    {
        $product = $this->productClient->getProductById($productId, urgent: true);
        $mergedFields = self::mergeCustomFields($product->rawCustomFields, $customFields);
        $this->updateProductField($productId, 'customFields', $mergedFields);
    }

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function updateFilters(int $productId, array $filters): void
    {
        $product = $this->productClient->getProductById($productId, urgent: true);
        $mergedFilters = $this->mergeFilters($product->rawFilters, $filters);
        $this->updateProductField($productId, 'filters', $mergedFilters);
    }

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function updateComparePrice(int $productId, ?float $comparePrice): void
    {
        $this->updateProductField($productId, 'comparePrice', $comparePrice ?? 0);
    }

    /**
     * @param array<string|int, mixed>|float|int|null $data
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function updateProductField(int $productId, string $fieldName, array|float|int|null $data): void
    {
        $this->transport->put(
            self::ENDPOINT_PRODUCTS . '/' . $productId,
            [$fieldName => $data],
            strategy: self::RETRIES_THAT_FIT_THE_JOB_TIMEOUT,
        );
    }

    /**
     * @param array<int|string, list<string>> $existing
     * @param array<int, list<string>|FilterValueChange|null> $newFilters
     *
     * @return array<int|string, list<string>>
     */
    private function mergeFilters(array $existing, array $newFilters): array
    {
        $merged = $existing;

        foreach ($newFilters as $optionNo => $update) {
            $values = $update instanceof FilterValueChange
                ? $update->applyTo($existing[$optionNo] ?? [])
                : $update;

            if ($values === null || $values === []) {
                unset($merged[$optionNo]);
            } else {
                $merged[$optionNo] = $values;
            }
        }

        return $merged;
    }
}
