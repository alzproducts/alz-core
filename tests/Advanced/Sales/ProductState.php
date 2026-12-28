<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

/**
 * What one side, ShopWired or the local copy, holds about the product.
 */
final readonly class ProductState
{
    /**
     * @param array<string, SkuPrice>   $prices       by SaleSku value
     * @param list<int>                 $categoryIds
     * @param array<string, string|int> $customFields only the fields that have a value
     */
    public function __construct(
        public array $prices,
        public array $categoryIds,
        public array $customFields,
    ) {}

    public function price(SaleSku $sku): SkuPrice
    {
        return $this->prices[$sku->value] ?? throw new LogicException("No price for {$sku->value}");
    }

    public function basePrice(SaleSku $sku): float
    {
        return $this->price($sku)->base
            ?? $this->price(SaleSku::Parent)->base
            ?? throw new LogicException('The parent always has a base price');
    }

    public function salePrice(SaleSku $sku): ?float
    {
        return $this->price($sku)->sale ?? $this->price(SaleSku::Parent)->sale;
    }

    public function isOnSale(SaleSku $sku): bool
    {
        $sale = $this->salePrice($sku);

        return $sale !== null && $sale > 0.0 && $sale < $this->basePrice($sku);
    }

    /**
     * @return list<SaleSku>
     */
    public function onSaleSkus(): array
    {
        return \array_values(\array_filter(SaleSku::cases(), $this->isOnSale(...)));
    }

    public function isInCategory(int $categoryId): bool
    {
        return \in_array($categoryId, $this->categoryIds, true);
    }

    public function withPrice(SaleSku $sku, ?float $base, ?float $sale): self
    {
        $current = $this->price($sku);

        return new self(
            [...$this->prices, $sku->value => new SkuPrice($base ?? $current->base, $sale ?? $current->sale)],
            $this->categoryIds,
            $this->customFields,
        );
    }

    /**
     * @param list<int> $categoryIds
     */
    public function withCategories(array $categoryIds): self
    {
        return new self($this->prices, $categoryIds, $this->customFields);
    }

    /**
     * @param array<string, string|int> $customFields an empty value clears its field
     */
    public function withCustomFields(array $customFields): self
    {
        return new self(
            $this->prices,
            $this->categoryIds,
            \array_filter([...$this->customFields, ...$customFields], static fn(string|int $value): bool => $value !== ''),
        );
    }

    public function aDayLater(): self
    {
        $dates = \array_filter(\array_intersect_key(
            $this->customFields,
            [SaleCustomField::DateStart->value => true, SaleCustomField::DateEnd->value => true],
        ), \is_int(...));

        return $this->withCustomFields(\array_map(static fn(int $date): int => SaleSettings::toShopwiredDate(
            new DateTimeImmutable("@{$date}")->setTimezone(new DateTimeZone(SaleSettings::DATE_TIMEZONE))->modify('-1 day'),
        ), $dates));
    }
}
