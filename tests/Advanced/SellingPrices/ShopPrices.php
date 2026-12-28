<?php

declare(strict_types=1);

namespace Tests\Advanced\SellingPrices;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use DateTimeImmutable;
use LogicException;

/**
 * The prices ShopWired holds for one product, in gross pence, and what each SKU sells at by the glossary's "On sale". The first
 * SKU is the parent, whose own price is always set. A sale price of null was never set; one of 0 was taken off, which stops a
 * variation taking its parent's.
 *
 * @phpstan-type SkuPrice array{price: int|null, sale: int|null}
 */
final readonly class ShopPrices
{
    public const int PRODUCT_ID = 1001;

    /** Four different SKUs, three of which PHP's == takes for one. */
    public const array SKUS = ['1000', '1e3', '01000', 'V-4'];

    /**
     * @param non-empty-list<SkuPrice> $own by place in SKUS
     */
    public function __construct(private array $own) {}

    /**
     * @return non-empty-list<string>
     */
    public function skus(): array
    {
        return \array_slice(self::SKUS, 0, \count($this->own));
    }

    /**
     * @return array{SellingPriceGross: string, SellingPriceNet: string} what Linnworks holds when it has the price this SKU sells at
     */
    public function linnworksProperties(string $sku): array
    {
        $gross = $this->activeSalePrice($sku) ?? $this->price($sku);

        return ['SellingPriceGross' => self::text($gross), 'SellingPriceNet' => self::text(self::net($gross))];
    }

    public static function net(int $grossPence): int
    {
        return \intdiv($grossPence * 10 + 6, 12);
    }

    /**
     * @return array{int, int|null} the price and the sale price it sells at, its parent's where it has none of its own
     */
    public function priceAndSale(string $sku): array
    {
        return [$this->price($sku), $this->activeSalePrice($sku)];
    }

    public function hasOwnSalePriceNotBelowItsPrice(string $sku): bool
    {
        return ($this->own($sku)['sale'] ?? 0) >= $this->price($sku);
    }

    public function with(UpdatePriceCommand $command): self
    {
        $own = $this->own;
        $place = self::place($command->sku->value);
        $current = $this->own($command->sku->value);
        $own[$place] = [
            'price' => self::pence($command->price?->toGross()) ?? $current['price'],
            'sale' => self::pence($command->salePrice?->toGross()) ?? $current['sale'],
        ];

        return new self($own);
    }

    public function product(): Product
    {
        $parent = $this->own[0];
        $variations = [];
        foreach (\array_slice($this->skus(), 1) as $sku) {
            $variations[] = $this->variation($sku);
        }

        return new Product(
            id: self::PRODUCT_ID,
            sku: self::SKUS[0],
            gtin: null,
            title: 'Product',
            description: null,
            slug: 'product',
            url: 'https://example.com/product',
            price: $this->price(self::SKUS[0]) / 100,
            costPrice: null,
            salePrice: self::pounds($parent['sale']),
            comparePrice: null,
            stock: 1,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: $variations,
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
    }

    private function price(string $sku): int
    {
        return $this->own($sku)['price'] ?? $this->own[0]['price'] ?? throw new LogicException('The parent has a price');
    }

    private function activeSalePrice(string $sku): ?int
    {
        $sale = $this->own($sku)['sale'] ?? $this->own[0]['sale'];

        return $sale !== null && $sale > 0 && $sale < $this->price($sku) ? $sale : null;
    }

    private function variation(string $sku): ProductVariation
    {
        ['price' => $price, 'sale' => $sale] = $this->own($sku);

        return new ProductVariation(
            id: self::PRODUCT_ID + self::place($sku),
            productExternalId: self::PRODUCT_ID,
            sku: $sku,
            priceOverride: self::pounds($price),
            costPrice: null,
            salePrice: self::pounds($sale),
            stock: 1,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }

    /**
     * @return SkuPrice
     */
    private function own(string $sku): array
    {
        return $this->own[self::place($sku)] ?? throw new LogicException("ShopWired has no SKU {$sku}");
    }

    private static function place(string $sku): int
    {
        $place = \array_search($sku, self::SKUS, true);

        return \is_int($place) ? $place : throw new LogicException("Unknown SKU {$sku}");
    }

    private static function text(int $pence): string
    {
        return \sprintf('%d.%02d', \intdiv($pence, 100), $pence % 100);
    }

    private static function pounds(?int $pence): ?float
    {
        return $pence === null ? null : $pence / 100;
    }

    private static function pence(?float $pounds): ?int
    {
        return $pounds === null ? null : (int) \round($pounds * 100);
    }
}
