<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Filters\ValueObjects\ProductFilter;
use App\Domain\Inventory\ValueObjects\Weight;
use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class Product
{
    /**
     * @param list<int> $categoryIds
     * @param list<ProductVariation>|null $variations
     * @param list<ProductImage> $images
     * @param array<string, mixed> $rawCustomFields
     * @param array<int|string, list<string>> $rawFilters
     * @param list<ProductFilter> $filters
     */
    public function __construct(
        public int $id,
        public ?string $sku,
        public ?Gtin $gtin,
        public string $title,
        public ?string $description,
        public string $slug,
        public string $url,
        public float $price,
        public ?float $costPrice,
        public ?float $salePrice,
        public ?float $comparePrice,
        public int $stock,
        public bool $isActive,
        public bool $vatExclusive,
        public bool $vatRelief,
        public ?Weight $weight,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public array $categoryIds,
        public ?array $variations,
        public array $images,
        public array $rawCustomFields,
        public CustomFieldValueList $customFields,
        public array $rawFilters,
        public array $filters,
        public ?int $sortOrder,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
        Assert::greaterThan($id, 0, 'Product ID must be positive');
        Assert::notEmpty($title, 'Product title cannot be empty');
        Assert::notEmpty($slug, 'Product slug cannot be empty');
        Assert::greaterThanEq($price, 0, 'Price cannot be negative');
    }

    public function hasVariations(): bool
    {
        return $this->variations !== null && $this->variations !== [];
    }

    public function totalStock(): int
    {
        if ($this->variations === null || $this->variations === []) {
            return $this->stock;
        }

        return \array_sum(\array_map(
            static fn(ProductVariation $v): int => $v->stock,
            $this->variations,
        ));
    }

    public function isOnSale(): bool
    {
        return self::isSaleActive($this->salePrice, $this->price);
    }

    public function effectivePrice(): float
    {
        if (self::isSaleActive($this->salePrice, $this->price)) {
            return $this->salePrice;
        }

        return $this->price;
    }

    /** @return list<Sku> */
    public function allSkus(): array
    {
        $skus = [];

        if ($this->sku !== null && $this->sku !== '') {
            $skus[] = Sku::fromTrusted($this->sku);
        }

        foreach ($this->variations ?? [] as $variation) {
            if ($variation->sku !== null && $variation->sku !== '') {
                $skus[] = Sku::fromTrusted($variation->sku);
            }
        }

        return $skus;
    }

    public function primaryImage(): ?ProductImage
    {
        return $this->images[0] ?? null;
    }

    /**
     * @phpstan-assert-if-true float $salePrice
     */
    public static function isSaleActive(?float $salePrice, float $price): bool
    {
        return $salePrice !== null && $salePrice > 0 && $salePrice < $price;
    }

    /**
     * @return list<Sku>
     */
    public function allOnSaleSkus(): array
    {
        $skus = [];

        if ($this->sku !== null && $this->sku !== '' && self::isSaleActive($this->salePrice, $this->price)) {
            $skus[] = Sku::fromTrusted($this->sku);
        }

        return [...$skus, ...ProductVariation::onSaleSkus($this->variations ?? [], $this->price, $this->salePrice)];
    }

    public function getFilter(string $title): ?ProductFilter
    {
        return \array_find(
            $this->filters,
            static fn(ProductFilter $filter): bool => $filter->title() === $title,
        );
    }

}
