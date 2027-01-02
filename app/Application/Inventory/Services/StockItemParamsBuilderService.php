<?php

declare(strict_types=1);

namespace App\Application\Inventory\Services;

use App\Application\Inventory\DTOs\VariationProcessingContextDTO;
use App\Application\Inventory\Params\CreateStockItemParams;
use App\Domain\Catalog\Product\Resolvers\VariationImageResolver;
use App\Domain\Catalog\Product\Resolvers\VariationOptionMatcher;
use App\Domain\Catalog\Product\Resolvers\VariationPriceResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Inventory\Enums\ExtendedPropertyName;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;
use Webmozart\Assert\Assert;

final readonly class StockItemParamsBuilderService
{
    public function __construct(
        private VariationPriceResolver $priceResolver,
        private VariationImageResolver $imageResolver,
        private VariationOptionMatcher $optionMatcher,
    ) {}

    public function build(ProductVariation $variation, VariationProcessingContextDTO $context): CreateStockItemParams
    {
        $supplier = $context->template->getDefaultSupplier();
        Assert::notNull($supplier, 'Template must have a default supplier (validated in validateTemplate)');

        $prices = $this->priceResolver->resolveFromProduct($variation, $context->product);
        $taxRate = $context->product->vatExclusive ? TaxRate::zero() : TaxRate::standard();

        $optionValues = $variation->optionValuesString();
        $title = $optionValues !== ''
            ? $context->product->title . ' - ' . $optionValues
            : $context->product->title;

        $retailPrice = $context->product->vatExclusive
            ? Money::zeroRated($prices->price)
            : Money::inclusive($prices->price);

        $purchasePrice = $this->resolvePurchasePrice($variation, $prices->costPrice, $context->standardSignProduct);

        $mpn = $context->command->copyParentMpn
            ? $supplier->code
            : $variation->mpn;

        $imageUrl = $this->imageResolver->resolveUrl($variation, $context->product->images);

        return new CreateStockItemParams(
            categoryId: new Guid($context->template->categoryId),
            title: $title,
            retailPrice: $retailPrice,
            taxRate: $taxRate,
            supplierId: $context->command->noSupplier ? null : $supplier->supplierId,
            purchasePrice: $context->command->noSupplier ? null : $purchasePrice,
            barcode: $variation->gtin,
            mpn: $mpn,
            supplierCode: $context->command->noSupplier ? null : $supplier->code,
            extendedProperties: [
                ExtendedPropertyName::ShopId->value => (string) $variation->id,
            ],
            imageUrl: $imageUrl,
        );
    }

    private function resolvePurchasePrice(
        ProductVariation $variation,
        ?float $variationCost,
        ?Product $standardSignProduct,
    ): ?Money {
        $cost = $this->standardSignCost($variation, $standardSignProduct) ?? $variationCost;

        return $cost !== null ? Money::exclusive($cost) : null;
    }

    private function standardSignCost(ProductVariation $variation, ?Product $standardSignProduct): ?float
    {
        if ($standardSignProduct === null) {
            return null;
        }

        $matched = $this->optionMatcher->findMatch($variation, $standardSignProduct->variations ?? []);

        return $matched !== null
            ? $this->priceResolver->resolveFromProduct($matched, $standardSignProduct)->costPrice
            : null;
    }
}
