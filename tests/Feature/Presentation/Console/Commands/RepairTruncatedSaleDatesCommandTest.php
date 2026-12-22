<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\RepairTruncatedSaleDatesUseCase;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Presentation\Console\Commands\RepairTruncatedSaleDatesCommand;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(RepairTruncatedSaleDatesCommand::class)]
#[CoversClass(RepairTruncatedSaleDatesUseCase::class)]
#[Group('bypass-finals')]
final class RepairTruncatedSaleDatesCommandTest extends TestCase
{
    private const int TRUNCATED_PRODUCT_ID = 2657747;

    private const int HEALTHY_PRODUCT_ID = 2669822;

    private const int NO_START_IN_SETTINGS_PRODUCT_ID = 3000001;

    private ProductUpdateClientInterface&MockInterface $updateClient;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $productRepository->shouldReceive('findProductViewsOnSale')->andReturn([
            self::viewWithSaleDates(self::TRUNCATED_PRODUCT_ID, [SaleCustomField::DateEnd->value => 2026]),
            self::viewWithSaleDates(self::HEALTHY_PRODUCT_ID, [SaleCustomField::DateEnd->value => self::londonMidnight('2099-12-31')]),
            self::viewWithSaleDates(self::NO_START_IN_SETTINGS_PRODUCT_ID, [
                SaleCustomField::DateStart->value => 2026,
                SaleCustomField::DateEnd->value => 2027,
            ]),
        ]);

        $settingsRepository = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $settingsRepository->shouldReceive('findByProduct')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === self::TRUNCATED_PRODUCT_ID))
            ->andReturn(new SaleSettings(saleReason: 'Summer sale', saleEndDate: new DateTimeImmutable('2026-07-31')));
        $settingsRepository->shouldReceive('findByProduct')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === self::NO_START_IN_SETTINGS_PRODUCT_ID))
            ->andReturn(new SaleSettings(
                saleReason: 'Winter sale',
                saleStartDate: new DateTimeImmutable('1970-01-01'),
                saleEndDate: new DateTimeImmutable('2027-01-31'),
            ));

        $this->updateClient = Mockery::mock(ProductUpdateClientInterface::class);

        $this->app->instance(ProductRepositoryInterface::class, $productRepository);
        $this->app->instance(SaleSettingsRepositoryInterface::class, $settingsRepository);
        $this->app->instance(ProductUpdateClientInterface::class, $this->updateClient);
    }

    #[Test]
    public function repair_restores_truncated_sale_end_from_settings(): void
    {
        $this->updateClient->shouldReceive('updateCustomFields')
            ->once()
            ->with(self::TRUNCATED_PRODUCT_ID, [SaleCustomField::DateEnd->value => self::londonMidnight('2026-07-31')]);
        $this->updateClient->shouldReceive('updateCustomFields')
            ->once()
            ->with(self::NO_START_IN_SETTINGS_PRODUCT_ID, [SaleCustomField::DateEnd->value => self::londonMidnight('2027-01-31')]);

        $this->artisan('shopwired:repair-sale-dates')
            ->expectsOutputToContain((string) self::TRUNCATED_PRODUCT_ID)
            ->doesntExpectOutputToContain((string) self::HEALTHY_PRODUCT_ID)
            ->assertSuccessful();
    }

    #[Test]
    public function repair_lists_a_truncated_field_with_no_real_settings_date_as_not_repaired(): void
    {
        $this->updateClient->shouldReceive('updateCustomFields');

        $this->artisan('shopwired:repair-sale-dates', ['--dry-run' => true])
            ->expectsTable(['Product ID', 'Field', 'Would restore'], [
                [(string) self::TRUNCATED_PRODUCT_ID, SaleCustomField::DateEnd->value, '31/07/2026'],
                [(string) self::NO_START_IN_SETTINGS_PRODUCT_ID, SaleCustomField::DateStart->value, 'NOT REPAIRED: no date in sale settings'],
                [(string) self::NO_START_IN_SETTINGS_PRODUCT_ID, SaleCustomField::DateEnd->value, '31/01/2027'],
            ])
            ->assertSuccessful();
    }

    #[Test]
    public function repair_dry_run_changes_nothing(): void
    {
        $this->updateClient->shouldNotReceive('updateCustomFields');

        $this->artisan('shopwired:repair-sale-dates', ['--dry-run' => true])
            ->expectsOutputToContain((string) self::TRUNCATED_PRODUCT_ID)
            ->expectsOutputToContain('31/07/2026')
            ->assertSuccessful();
    }

    /**
     * @param array<string, int> $storedTimestamps sale date field name => the timestamp ShopWired holds
     */
    private static function viewWithSaleDates(int $productId, array $storedTimestamps): ProductView&MockInterface
    {
        $fields = [];
        foreach ($storedTimestamps as $name => $timestamp) {
            $fields[$name] = DateTimeCustomFieldValue::fromTimestamp(new ConfiguredFieldDefinition(
                new Uuid('11111111-2222-3333-4444-555555555555'),
                new CustomFieldDefinition(
                    shopwiredId: \count($fields) + 1,
                    name: $name,
                    type: CustomFieldType::Date,
                    label: $name,
                    itemType: CustomFieldItemType::Product,
                    sortOrder: null,
                    allowedValues: null,
                ),
                null,
                null,
            ), $timestamp);
        }

        $view = Mockery::mock(ProductView::class);
        $view->id = IntId::from($productId);
        $view->shouldReceive('getCustomField')
            ->andReturnUsing(static fn(string $name): ?AbstractCustomFieldValue => $fields[$name] ?? null);

        return $view;
    }

    private static function londonMidnight(string $date): int
    {
        return new DateTimeImmutable($date, new DateTimeZone('Europe/London'))->getTimestamp();
    }
}
