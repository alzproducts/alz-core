<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\Enums\ProductType;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\RetryStrategy;

final readonly class BasicProductUpdateClient implements BasicProductUpdateClientInterface
{
    private const string ENDPOINT_PRODUCTS = 'products';

    public function __construct(
        private ShopwiredTransportInterface $transport,
        private ProductRepositoryInterface $productRepository,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws ResourceNotAvailableException
     * @throws InvalidCustomFieldValueException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    public function update(UpdateBasicProductCommand $command): void
    {
        if (! $command->hasAnyUpdate()) {
            return;
        }

        $entity = $this->resolveEntity($command);
        $payload = $this->buildPayload($command);
        // intentional: UpdateSkuJob's 110 s must also cover the read-back and the Linnworks undo after a hung rename
        $strategy = $command->newSku !== null ? RetryStrategy::Urgent : RetryStrategy::Background;

        if ($entity instanceof Product) {
            $this->updateProduct($entity->id, $payload, $strategy);
        } else {
            $this->updateVariation($entity, $payload, $strategy);
        }
    }

    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    private function resolveEntity(UpdateBasicProductCommand $command): Product|ProductVariation
    {
        return match ($command->type) {
            ProductType::Main => $this->productRepository->getProduct($command->identifier),
            ProductType::Variation => $this->productRepository->getVariation($command->identifier),
            null => $this->productRepository->getBasicProduct($command->identifier),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(UpdateBasicProductCommand $command): array
    {
        $payload = [];

        if ($command->newSku !== null) {
            $payload['sku'] = $command->newSku->value;
        }

        if ($command->costPrice !== null) {
            $payload['costPrice'] = $command->costPrice->toGross();
        }

        if ($command->weight !== null) {
            $payload['weight'] = $command->weight->inKilograms();
        }

        if ($command->gtin !== null) {
            $payload['gtin'] = $command->gtin->value;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    private function updateProduct(int $productId, array $payload, RetryStrategy $strategy): void
    {
        $this->transport->put(
            self::ENDPOINT_PRODUCTS . '/' . $productId,
            $payload,
            strategy: $strategy,
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    private function updateVariation(ProductVariation $variation, array $payload, RetryStrategy $strategy): void
    {
        $endpoint = \sprintf(
            '%s/%d/variations/%d',
            self::ENDPOINT_PRODUCTS,
            $variation->productExternalId,
            $variation->id,
        );

        $this->transport->put($endpoint, $payload, strategy: $strategy);
    }
}
