<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\PricingUpdate;

use App\Application\Shopwired\PricingUpdate\PriceCommandPreFlightService;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PriceCommandPreFlightService::class)]
final class PriceCommandPreFlightServiceTest extends TestCase
{
    #[Test]
    public function validate_vat_round_trip_accepts_vat_safe_prices(): void
    {
        $this->expectNotToPerformAssertions();

        PriceCommandPreFlightService::validateVatRoundTrip([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-1'), price: Money::inclusive(24.00), salePrice: Money::inclusive(18.00)),
        ]);
    }

    #[Test]
    public function validate_vat_round_trip_throws_on_a_vat_unsafe_price(): void
    {
        $this->expectException(ValidationFailedException::class);

        PriceCommandPreFlightService::validateVatRoundTrip([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-1'), price: Money::inclusive(0.03)),
        ]);
    }

    #[Test]
    public function validate_commands_fails_a_sku_that_does_not_belong_to_the_product(): void
    {
        $result = PriceCommandPreFlightService::validateCommands(
            [new UpdatePriceCommand(Sku::fromTrusted('STRANGER-1'), price: Money::inclusive(20.00))],
            self::product(),
            [],
        );

        self::assertSame([], $result->validated);
        self::assertSame([], $result->skipped);
        self::assertCount(1, $result->permanentFailures);
        self::assertSame('STRANGER-1', $result->permanentFailures[0]->sku?->value);
        self::assertSame('SKU does not belong to product 1', $result->permanentFailures[0]->error);
    }

    #[Test]
    public function validate_commands_skips_a_command_that_changes_nothing(): void
    {
        $result = PriceCommandPreFlightService::validateCommands(
            [new UpdatePriceCommand(Sku::fromTrusted('MASTER-1'), price: Money::inclusive(10.00))],
            self::product(),
            ['MASTER-1' => ProductRetailPricing::forMainProduct(10.00, null)],
        );

        self::assertSame([], $result->validated);
        self::assertSame([], $result->permanentFailures);
        self::assertCount(1, $result->skipped);
        self::assertSame('MASTER-1', $result->skipped[0]->sku->value);
        self::assertSame('Prices unchanged: base £10.00, sale £0.00, rrp £0.00', $result->skipped[0]->reason);
    }

    #[Test]
    public function validate_commands_fails_a_sale_price_not_below_the_current_base_price(): void
    {
        $result = PriceCommandPreFlightService::validateCommands(
            [new UpdatePriceCommand(Sku::fromTrusted('VAR-1'), salePrice: Money::inclusive(12.00))],
            self::product(),
            ['VAR-1' => ProductRetailPricing::forMainProduct(10.00, null)],
        );

        self::assertSame([], $result->validated);
        self::assertCount(1, $result->permanentFailures);
        self::assertSame('VAR-1', $result->permanentFailures[0]->sku?->value);
        self::assertSame('salePrice (£12.00) must be less than basePrice (£10.00)', $result->permanentFailures[0]->error);
    }

    #[Test]
    public function validate_commands_resolves_a_partial_update_against_current_pricing(): void
    {
        $result = PriceCommandPreFlightService::validateCommands(
            [new UpdatePriceCommand(Sku::fromTrusted('VAR-1'), price: Money::inclusive(30.00))],
            self::product(),
            ['VAR-1' => ProductRetailPricing::forMainProduct(25.00, 20.00, 40.00)],
        );

        self::assertSame([], $result->skipped);
        self::assertSame([], $result->permanentFailures);
        self::assertCount(1, $result->validated);
        $effective = $result->validated[0]->effectivePricing;
        self::assertSame(30.00, $effective->basePrice->toGross());
        self::assertSame(20.00, $effective->salePrice?->toGross());
        self::assertSame(40.00, $effective->rrp?->toGross());
    }

    #[Test]
    public function validate_commands_resolves_a_zero_sale_price_as_clearing_the_sale(): void
    {
        $result = PriceCommandPreFlightService::validateCommands(
            [new UpdatePriceCommand(Sku::fromTrusted('MASTER-1'), salePrice: Money::inclusive(0.0))],
            self::product(),
            ['MASTER-1' => ProductRetailPricing::forMainProduct(25.00, 20.00)],
        );

        self::assertCount(1, $result->validated);
        self::assertNull($result->validated[0]->effectivePricing->salePrice);
    }

    #[Test]
    public function validate_commands_sorts_a_mixed_batch_into_each_outcome(): void
    {
        $result = PriceCommandPreFlightService::validateCommands(
            [
                new UpdatePriceCommand(Sku::fromTrusted('MASTER-1'), price: Money::inclusive(15.00)),
                new UpdatePriceCommand(Sku::fromTrusted('STRANGER-1'), price: Money::inclusive(15.00)),
                new UpdatePriceCommand(Sku::fromTrusted('VAR-1'), price: Money::inclusive(10.00)),
            ],
            self::product(),
            [
                'MASTER-1' => ProductRetailPricing::forMainProduct(10.00, null),
                'VAR-1' => ProductRetailPricing::forMainProduct(10.00, null),
            ],
        );

        self::assertSame(['MASTER-1'], \array_keys($result->resolvedBySku()));
        self::assertSame('VAR-1', $result->skipped[0]->sku->value);
        self::assertSame('STRANGER-1', $result->permanentFailures[0]->sku?->value);
    }

    #[Test]
    public function validate_commands_rejects_an_owned_sku_without_pricing_data(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Owned SKU VAR-1 must have pricing data');

        PriceCommandPreFlightService::validateCommands(
            [new UpdatePriceCommand(Sku::fromTrusted('VAR-1'), price: Money::inclusive(15.00))],
            self::product(),
            [],
        );
    }

    private static function product(): Product
    {
        return new Product(
            id: 1,
            sku: 'MASTER-1',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: 10.00,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 100,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: [
                new ProductVariation(
                    id: 11,
                    productExternalId: 1,
                    sku: 'VAR-1',
                    priceOverride: 10.00,
                    costPrice: null,
                    salePrice: null,
                    stock: 50,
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
