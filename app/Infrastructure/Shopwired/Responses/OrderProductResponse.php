<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Catalog\Order\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Shopwired\PreorderInfo;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/listorders
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderProductResponse extends Data
{
    /**
     * @param list<array{name: string, value: string}> $variation
     * @param list<array{name: string, value: string}> $customFields
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $sku,
        public readonly float $price,
        public readonly float $priceVat,
        public readonly float $total,
        public readonly float $totalVat,
        public readonly float $originalPrice,
        public readonly int $quantity,
        public readonly ?float $vatRate = null,
        public readonly ?string $comments = null,
        public readonly ?float $costPrice = null,
        public readonly array $variation = [],
        public readonly array $customFields = [],
    ) {}

    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(int $orderExternalId): OrderProduct
    {
        $preorder = PreorderInfo::fromComments($this->comments);

        return new OrderProduct(
            productId: $this->id,
            orderExternalId: $orderExternalId,
            title: $this->title,
            sku: $this->sku,
            price: $this->price,
            priceVat: $this->priceVat,
            total: $this->total,
            totalVat: $this->totalVat,
            originalPrice: $this->originalPrice,
            costPrice: $this->costPrice,
            quantity: $this->quantity,
            vatRate: $this->vatRate,
            comments: $this->comments ?? '',
            isPreorder: $preorder->isPreorder,
            preorderDate: $preorder->date,
            variation: \array_map(ProductVariation::fromArray(...), $this->variation),
            customFields: $this->customFields,
        );
    }
}
