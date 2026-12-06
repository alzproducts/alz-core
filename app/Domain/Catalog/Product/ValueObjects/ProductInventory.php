<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Inventory\Enums\WeightUnit;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\Weight;

final readonly class ProductInventory
{
    public ?Gtin $barcode;

    public ?Weight $weight;

    public ?Dimensions $dimensions;

    public function __construct(
        ?string $barcode,
        public ?int $minimumLevel,
        ?float $weight,
        ?string $weightUnit,
        ?float $height,
        ?float $width,
        ?float $depth,
        public bool $isComposite,
        public string $categoryName,
    ) {
        $this->barcode = Gtin::tryFromString($barcode);
        $this->weight = self::parseWeight($weight, $weightUnit);
        $this->dimensions = self::parseDimensions($height, $width, $depth);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'barcode' => $this->barcode?->value,
            'minimum_level' => $this->minimumLevel,
            'weight' => $this->weight !== null ? [
                'value' => $this->weight->value,
                'unit' => $this->weight->unit->value,
            ] : null,
            'dimensions' => $this->dimensions !== null ? [
                'height' => $this->dimensions->height,
                'width' => $this->dimensions->width,
                'depth' => $this->dimensions->depth,
            ] : null,
            'is_composite' => $this->isComposite,
            'category_name' => $this->categoryName,
        ];
    }

    private static function parseWeight(?float $weight, ?string $weightUnit): ?Weight
    {
        if ($weight === null) {
            return null;
        }

        $unit = $weightUnit !== null ? WeightUnit::tryFrom($weightUnit) : null;

        return new Weight($weight, $unit ?? WeightUnit::Kilogram);
    }

    private static function parseDimensions(?float $height, ?float $width, ?float $depth): ?Dimensions
    {
        if ($height === null && $width === null && $depth === null) {
            return null;
        }

        return new Dimensions($height ?? 0.0, $width ?? 0.0, $depth ?? 0.0);
    }
}
