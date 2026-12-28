<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\PricingUpdate;

use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\SaleStatePersistenceService;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleSubmissionContext;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\Matcher\Closure as ClosureMatcher;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SaleStatePersistenceService::class)]
final class SaleStatePersistenceServiceTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private SaleStatePersistenceService $service;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->service = new SaleStatePersistenceService(
            $this->saleSettingsRepo,
            Mockery::mock(SaleReconciliationDispatcherInterface::class),
            Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
        );
    }

    #[Test]
    public function a_price_update_without_sale_settings_touches_no_sale_state(): void
    {
        $this->saleSettingsRepo->shouldNotReceive('save');

        self::assertNull($this->persist(null));
    }

    #[Test]
    public function adding_a_sale_saves_its_settings_and_returns_no_removal_context(): void
    {
        $settings = new SaleSettings(saleReason: 'Clearance');
        $this->saleSettingsRepo->expects('save')->with(self::productId(), $settings);

        self::assertNull($this->persist($settings));
    }

    #[Test]
    public function a_removal_returns_what_the_settings_held_and_leaves_them_in_place(): void
    {
        $endDate = new DateTimeImmutable('2026-12-31');
        $this->saleSettingsRepo->expects('findByProduct')->with(self::productId())->andReturn(
            new SaleSettings(saleReason: 'Clearance', saleEndDate: $endDate, saleEndsStock: 7),
        );
        $this->saleSettingsRepo->shouldNotReceive('save');
        $this->saleSettingsRepo->shouldNotReceive('deleteUnlessSavedAfter');

        $context = $this->persist(SaleSettings::forRemoval(SaleRemovalReason::EndDateReached));

        self::assertNotNull($context);
        self::assertSame(SaleRemovalReason::EndDateReached, $context->removalReason);
        self::assertSame('Clearance', $context->saleReason);
        self::assertSame($endDate, $context->saleEndDate);
        self::assertSame(7, $context->saleEndsStock);
    }

    #[Test]
    public function a_removal_without_stored_settings_returns_only_the_reason(): void
    {
        $this->saleSettingsRepo->expects('findByProduct')->andReturnNull();

        $context = $this->persist(SaleSettings::forRemoval(SaleRemovalReason::SaleUnitsSold));

        self::assertNotNull($context);
        self::assertSame(SaleRemovalReason::SaleUnitsSold, $context->removalReason);
        self::assertNull($context->saleReason);
        self::assertNull($context->saleEndDate);
        self::assertNull($context->saleEndsStock);
    }

    /**
     * @return iterable<string, array{array<string, bool>, list<UpdatePriceCommand>, list<string>, bool}>
     */
    public static function removals(): iterable
    {
        $reprice = new UpdatePriceCommand(Sku::fromTrusted('B'), salePrice: Money::inclusive(5.00));

        yield 'every on-sale SKU cleared' => [['A' => true, 'B' => true, 'C' => false], [self::clearSale('A'), self::clearSale('B')], ['A', 'B'], true];
        yield 'another SKU not in the request' => [['A' => true, 'B' => true], [self::clearSale('A')], ['A'], false];
        yield 'another SKU only repriced' => [['A' => true, 'B' => true], [self::clearSale('A'), $reprice], ['A', 'B'], false];
        yield 'one SKU refused by ShopWired' => [['A' => true, 'B' => true], [self::clearSale('A'), self::clearSale('B')], ['A'], false];
        yield 'nothing was on sale' => [['A' => false], [], [], true];
    }

    /**
     * @param array<string, bool> $variationsOnSale
     * @param list<UpdatePriceCommand> $skuUpdates
     * @param list<string> $updatedSkus
     */
    #[Test]
    #[DataProvider('removals')]
    public function a_removal_deletes_the_settings_only_when_no_sku_stays_on_sale(array $variationsOnSale, array $skuUpdates, array $updatedSkus, bool $deleted): void
    {
        $startedAt = new DateTimeImmutable();
        $this->saleSettingsRepo->expects('deleteUnlessSavedAfter')->with(self::productId(), $startedAt)->times($deleted ? 1 : 0);

        $this->service->deleteSettingsOnceSaleEnded(
            self::product($variationsOnSale),
            $skuUpdates,
            \array_map(static fn(string $sku): Sku => Sku::fromTrusted($sku), $updatedSkus),
            $startedAt,
        );
    }

    private function persist(?SaleSettings $settings): ?SaleSubmissionContext
    {
        return $this->service->persistSaleStateBeforePriceWrite(IntId::from(self::PRODUCT_ID), $settings);
    }

    private static function clearSale(string $sku): UpdatePriceCommand
    {
        return new UpdatePriceCommand(Sku::fromTrusted($sku), salePrice: Money::inclusive(0.00));
    }

    private static function productId(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID);
    }

    /**
     * @param array<string, bool> $variationsOnSale variation SKU => whether it is on sale
     */
    private static function product(array $variationsOnSale): Product
    {
        $variations = [];
        foreach ($variationsOnSale as $sku => $onSale) {
            $variations[] = new ProductVariation(
                id: \count($variations) + 1,
                productExternalId: self::PRODUCT_ID,
                sku: $sku,
                priceOverride: 20.00,
                costPrice: null,
                salePrice: $onSale ? 15.00 : null,
                stock: 50,
                weight: null,
                gtin: null,
                mpn: null,
                imageIndex: null,
            );
        }

        return new Product(
            id: self::PRODUCT_ID,
            sku: 'MASTER',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: 20.00,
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
            variations: $variations,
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
