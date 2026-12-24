<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Linnworks\UpdateLinnworksSellingPriceEpsJob;
use DateTimeImmutable;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateLinnworksSellingPriceEpsJob::class)]
final class UpdateLinnworksSellingPriceEpsJobTest extends TestCase
{
    #[Test]
    public function it_writes_the_inherited_parent_sale_price_for_a_variation_without_prices(): void
    {
        $productClient = Mockery::mock(ProductClientInterface::class);
        $productClient->shouldReceive('getProductById')->once()->andReturn(self::productOnSaleWithInheritingVariation());

        $written = [];
        $client = Mockery::mock(InventoryUpdateClientInterface::class);
        $client->shouldReceive('setExtendedProperties')->once()->andReturnUsing(
            static function (Sku $sku, array $properties) use (&$written): void {
                /** @var list<ExtendedPropertyWrite> $properties */
                foreach ($properties as $property) {
                    $written[$sku->value][$property->name->value] = $property->value;
                }
            },
        );

        (new UpdateLinnworksSellingPriceEpsJob(IntId::from(1), Sku::fromTrusted('VAR-001')))
            ->handle($productClient, $client);

        self::assertSame(
            ['VAR-001' => ['SellingPriceGross' => '8.00', 'SellingPriceNet' => '6.67']],
            $written,
        );
    }

    #[Test]
    public function it_retries_without_writing_a_price_when_shopwired_cannot_be_read(): void
    {
        $productClient = Mockery::mock(ProductClientInterface::class);
        $productClient->expects('getProductById')->andThrow(new ExternalServiceUnavailableException('Shopwired'));
        $client = Mockery::mock(InventoryUpdateClientInterface::class);
        $client->expects('setExtendedProperties')->never();

        $this->expectException(ExternalServiceUnavailableException::class);

        (new UpdateLinnworksSellingPriceEpsJob(IntId::from(1), Sku::fromTrusted('VAR-001')))
            ->handle($productClient, $client);
    }

    private static function productOnSaleWithInheritingVariation(): Product
    {
        return new Product(
            id: 1,
            sku: 'MASTER-001',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: 10.00,
            costPrice: null,
            salePrice: 8.00,
            comparePrice: null,
            stock: 10,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: [
                new ProductVariation(
                    id: 1,
                    productExternalId: 1,
                    sku: 'VAR-001',
                    priceOverride: null,
                    costPrice: null,
                    salePrice: null,
                    stock: 10,
                    weight: null,
                    gtin: null,
                    mpn: null,
                    imageIndex: null,
                ),
            ],
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
        );
    }
}
