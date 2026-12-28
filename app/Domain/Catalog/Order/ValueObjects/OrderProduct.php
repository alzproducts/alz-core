<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class OrderProduct
{
    /**
     * @param array<int, ProductVariation> $variation
     * @param array<int, array{name: string, value: string}> $customFields
     */
    public function __construct(
        public ?int $productId,
        public int $orderExternalId,
        public string $title,
        public string $sku,
        public float $price,
        public float $priceVat,
        public float $total,
        public float $totalVat,
        public float $originalPrice,
        public ?float $costPrice,
        public int $quantity,
        public ?float $vatRate,
        public string $comments,
        public bool $isPreorder,
        public ?DateTimeImmutable $preorderDate = null,
        public array $variation = [],
        public array $customFields = [],
    ) {
        Assert::nullOrGreaterThan($productId, 0, 'Product ID must be positive');
        Assert::greaterThan($orderExternalId, 0, 'Order external ID must be positive');
        Assert::greaterThan($quantity, 0, 'Quantity must be positive');
        Assert::nullOrGreaterThanEq($vatRate, 0, 'VAT rate cannot be negative');
    }
}
