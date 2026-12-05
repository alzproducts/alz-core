<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Domain\Catalog\Product\Enums\ProductUpdatableField;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;

final readonly class ProductFieldUpdateClient implements ProductFieldUpdateClientInterface
{
    private const string ENDPOINT = 'products';

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function update(int $productId, ProductFieldUpdate ...$updates): void
    {
        if ($updates === []) {
            return;
        }

        $payload = [];
        foreach ($updates as $update) {
            $payload[self::mapField($update->field)] = $update->value;
        }

        $this->transport->put(self::ENDPOINT . '/' . $productId, $payload);
    }

    private static function mapField(ProductUpdatableField $field): string
    {
        return match ($field) {
            ProductUpdatableField::Title => 'title',
            ProductUpdatableField::Description => 'description',
            ProductUpdatableField::MetaTitle => 'metaTitle',
            ProductUpdatableField::MetaDescription => 'metaDescription',
            ProductUpdatableField::Categories => 'categories',
            ProductUpdatableField::SortOrder => 'sortOrder',
        };
    }
}
