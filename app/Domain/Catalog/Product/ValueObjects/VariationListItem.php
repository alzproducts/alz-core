<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use App\Domain\Catalog\Product\Resolvers\OneBasedIndexLookup;
use App\Domain\ValueObjects\IntId;

final readonly class VariationListItem
{
    public IntId $parentProductId;

    /** @var list<IntId> */
    public array $mainCategoryIds;

    public bool $hasFreeDelivery;

    /**
     * @param list<int> $mainCategoryIds
     */
    public function __construct(
        public ProductVariationView $variation,
        int $parentExternalId,
        public string $variationTitle,
        public VariationLinks $links,
        public bool $isActive,
        public bool $vatExclusive,
        public bool $vatRelief,
        public ?FreeDeliveryType $freeDelivery,
        array $mainCategoryIds,
        public ?ProductImage $resolvedImage = null,
        public ?SaleSettings $saleSettings = null,
    ) {
        $this->parentProductId = IntId::from($parentExternalId);
        $this->mainCategoryIds = \array_map(
            static fn(int $id): IntId => IntId::from($id),
            $mainCategoryIds,
        );
        $this->hasFreeDelivery = $freeDelivery !== null && ! $freeDelivery->isNone();
    }

    /**
     * @param list<array{id: int, url: string, description: string|null, sort_order: int}> $parentImages
     */
    public static function resolveImage(?int $imageIndex, array $parentImages): ?ProductImage
    {
        $imageData = OneBasedIndexLookup::at($imageIndex, $parentImages);

        return $imageData === null ? null : ProductImage::fromArray($imageData);
    }
}
