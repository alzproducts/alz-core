<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Factories;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Data\InvalidGtinException;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Infrastructure\Shopwired\Responses\ProductImageResponse;
use App\Infrastructure\Shopwired\Responses\ProductResponse;
use App\Infrastructure\Shopwired\Responses\ProductVariationOptionResponse;
use App\Infrastructure\Shopwired\Responses\ProductVariationResponse;
use App\Infrastructure\Shopwired\Responses\ProductWebhookResponse;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Optional;

final class ProductDomainFactory
{
    /**
     * @throws InvalidApiResponseException
     */
    public function fromResponse(ProductResponse $response): Product
    {
        return new Product(
            id: $response->id,
            sku: $response->sku === '' ? null : $response->sku,
            gtin: $this->buildGtin($response->gtin, $response->id),
            title: $response->title,
            description: $response->description,
            slug: $response->slug,
            url: $response->url,
            price: $response->price,
            costPrice: $response->costPrice,
            salePrice: $response->salePrice,
            comparePrice: $response->comparePrice,
            stock: $response->stock,
            isActive: $response->isActive,
            vatExclusive: $response->vatExclusive,
            vatRelief: $response->vatRelief,
            weight: $response->weight === null ? null : Weight::kilogram($response->weight),
            metaTitle: $response->metaTitle,
            metaDescription: $response->metaDescription,
            categoryIds: $response->getCategoryIds(),
            variations: $this->buildVariations($response->id, $response->variations),
            images: $this->buildImages($response->images),
            rawCustomFields: $response->customFields,
            customFields: CustomFieldValueList::empty(),
            rawFilters: $response->filters,
            filters: [],
            sortOrder: $response->sortOrder,
            createdAt: $response->createdAt,
            updatedAt: $response->updatedAt,
        );
    }

    /**
     * @throws InvalidApiResponseException
     */
    public function fromWebhookResponse(ProductWebhookResponse $response): Product
    {
        return new Product(
            id: $response->id,
            sku: $response->sku === '' ? null : $response->sku,
            gtin: $this->buildGtin($response->gtin, $response->id),
            title: $response->title,
            description: $response->description,
            slug: $response->slug,
            url: $response->url,
            price: $response->price,
            costPrice: $response->costPrice,
            salePrice: $response->salePrice,
            comparePrice: $response->comparePrice,
            stock: $response->stock,
            isActive: $response->isActive,
            vatExclusive: $response->vatExclusive,
            vatRelief: $response->vatRelief instanceof Optional ? false : $response->vatRelief,
            weight: $response->weight === null ? null : Weight::kilogram($response->weight),
            metaTitle: $response->metaTitle,
            metaDescription: $response->metaDescription,
            categoryIds: $response->getCategoryIds(),
            variations: $response->variations instanceof Optional
                ? []
                : $this->buildVariations($response->id, $response->variations),
            images: $response->images instanceof Optional
                ? []
                : $this->buildImages($response->images),
            rawCustomFields: $response->customFields instanceof Optional ? [] : $response->customFields,
            customFields: CustomFieldValueList::empty(),
            rawFilters: $response->filters instanceof Optional ? [] : $response->filters,
            filters: [],
            sortOrder: $response->sortOrder,
            createdAt: $response->createdAt,
            updatedAt: $response->updatedAt,
        );
    }

    /**
     * @param list<ProductVariationResponse> $variations
     *
     * @return list<ProductVariation>
     *
     * @throws InvalidApiResponseException
     */
    private function buildVariations(int $productExternalId, array $variations): array
    {
        $result = [];

        foreach ($variations as $variation) {
            $domainVariation = $variation->toDomain($productExternalId);

            if ($domainVariation->sku === null) {
                Log::notice('Product variation has missing SKU - consider fixing in ShopWired admin', [
                    'variation_id' => $domainVariation->id,
                    'product_external_id' => $productExternalId,
                    'options' => $this->buildOptionsDisplayString($variation),
                ]);
            }

            $result[] = $domainVariation;
        }

        return $result;
    }

    private function buildOptionsDisplayString(ProductVariationResponse $variation): string
    {
        if ($variation->values === []) {
            return '(no options)';
        }

        return \implode(', ', \array_map(
            static fn(ProductVariationOptionResponse $opt): string => "{$opt->option['name']}: {$opt->name}",
            $variation->values,
        ));
    }

    /**
     * @param list<ProductImageResponse> $images
     *
     * @return list<ProductImage>
     *
     * @throws InvalidApiResponseException
     */
    private function buildImages(array $images): array
    {
        return \array_map(
            static fn(ProductImageResponse $img): ProductImage => $img->toDomain(),
            $images,
        );
    }

    private function buildGtin(?string $gtin, int $productExternalId): ?Gtin
    {
        if ($gtin === null || $gtin === '' || $gtin === ProductResponse::GTIN_NOT_APPLICABLE) {
            return null;
        }

        try {
            return Gtin::fromString($gtin);
        } catch (InvalidGtinException $e) {
            Log::warning('Invalid GTIN in product - fix in ShopWired admin', [
                'product_external_id' => $productExternalId,
                'gtin' => $gtin,
                'reason' => $e->reason,
            ]);

            return null;
        }
    }
}
