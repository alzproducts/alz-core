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
        $this->saleSettingsRepo->shouldNotReceive('delete');

        self::assertNull($this->persist(null, self::product(['A' => true]), [self::clearSale('A')]));
    }

    #[Test]
    public function adding_a_sale_saves_its_settings_and_returns_no_removal_context(): void
    {
        $settings = new SaleSettings(saleReason: 'Clearance');
        $this->saleSettingsRepo->expects('save')->with(self::productId(), $settings);
        $this->saleSettingsRepo->shouldNotReceive('delete');

        self::assertNull($this->persist($settings, self::product(['A' => false]), []));
    }

    #[Test]
    public function removing_every_on_sale_sku_deletes_the_settings_and_returns_what_they_held(): void
    {
        $endDate = new DateTimeImmutable('2026-12-31');
        $this->saleSettingsRepo->expects('findByProduct')->with(self::productId())->andReturn(
            new SaleSettings(saleReason: 'Clearance', saleEndDate: $endDate, saleEndsStock: 7),
        );
        $this->saleSettingsRepo->expects('delete')->with(self::productId());
        $this->saleSettingsRepo->shouldNotReceive('save');

        $context = $this->persist(
            SaleSettings::forRemoval(SaleRemovalReason::EndDateReached),
            self::product(['A' => true, 'B' => true, 'C' => false]),
            [self::clearSale('A'), self::clearSale('B')],
        );

        self::assertNotNull($context);
        self::assertSame(SaleRemovalReason::EndDateReached, $context->removalReason);
        self::assertSame('Clearance', $context->saleReason);
        self::assertSame($endDate, $context->saleEndDate);
        self::assertSame(7, $context->saleEndsStock);
    }

    #[Test]
    public function preserves_sale_settings_while_another_sku_stays_on_sale(): void
    {
        $this->saleSettingsRepo->expects('findByProduct')->andReturn(new SaleSettings(saleReason: 'Clearance'));
        $this->saleSettingsRepo->shouldNotReceive('delete');

        $context = $this->persist(
            SaleSettings::forRemoval(SaleRemovalReason::Manual),
            self::product(['A' => true, 'B' => true]),
            [self::clearSale('A')],
        );

        self::assertSame('Clearance', $context?->saleReason);
    }

    #[Test]
    public function repricing_a_sale_does_not_count_as_removing_it(): void
    {
        $this->saleSettingsRepo->expects('findByProduct')->andReturn(new SaleSettings(saleReason: 'Clearance'));
        $this->saleSettingsRepo->shouldNotReceive('delete');

        $this->persist(
            SaleSettings::forRemoval(SaleRemovalReason::Manual),
            self::product(['A' => true, 'B' => true]),
            [self::clearSale('A'), new UpdatePriceCommand(Sku::fromTrusted('B'), salePrice: Money::inclusive(5.00))],
        );
    }

    #[Test]
    public function removing_a_sale_with_no_sku_on_sale_still_deletes_leftover_settings(): void
    {
        $this->saleSettingsRepo->expects('findByProduct')->andReturn(new SaleSettings(saleReason: 'Clearance'));
        $this->saleSettingsRepo->expects('delete')->with(self::productId());

        $this->persist(SaleSettings::forRemoval(SaleRemovalReason::Manual), self::product(['A' => false]), []);
    }

    #[Test]
    public function a_removal_without_stored_settings_returns_only_the_reason(): void
    {
        $this->saleSettingsRepo->expects('findByProduct')->andReturnNull();
        $this->saleSettingsRepo->expects('delete');

        $context = $this->persist(
            SaleSettings::forRemoval(SaleRemovalReason::SaleUnitsSold),
            self::product(['A' => true]),
            [self::clearSale('A')],
        );

        self::assertNotNull($context);
        self::assertSame(SaleRemovalReason::SaleUnitsSold, $context->removalReason);
        self::assertNull($context->saleReason);
        self::assertNull($context->saleEndDate);
        self::assertNull($context->saleEndsStock);
    }

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     */
    private function persist(?SaleSettings $settings, Product $product, array $skuUpdates): ?SaleSubmissionContext
    {
        return $this->service->persistSaleStateBeforePriceWrite(
            IntId::from(self::PRODUCT_ID),
            $settings,
            $product,
            $skuUpdates,
        );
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
