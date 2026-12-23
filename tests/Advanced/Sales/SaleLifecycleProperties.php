<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use Eris\Generator;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

/**
 * One product's sale from start to end, whatever the order of events and whenever ShopWired fails.
 */
#[CoversNothing]
final class SaleLifecycleProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function no_sku_is_ever_charged_a_price_nobody_set(): void
    {
        $this->property(self::assertSalePricesWereAskedFor(...), self::steps());
    }

    #[Test]
    public function base_prices_never_change_during_a_sale(): void
    {
        $this->property(self::assertBasePricesAreTheLastOnesSet(...), self::steps());
    }

    #[Test]
    public function a_product_keeps_its_other_categories_through_any_sale(): void
    {
        $this->property(self::assertOtherCategoriesStay(...), self::steps());
    }

    #[Test]
    public function the_sale_category_matches_the_price_once_the_queue_is_empty(): void
    {
        $this->property(self::assertCategoryMatchesPrice(...), self::steps());
    }

    #[Test]
    public function a_sale_ends_after_the_end_date_last_saved(): void
    {
        $this->property(self::assertChecksEndOnlyExpiredSales(...), self::steps());
    }

    /**
     * @return Generator<mixed> a list of whole numbers, each read as one SaleStep
     */
    private static function steps(): Generator
    {
        return Generators::seq(WholeNumber::between(0, SaleStep::HIGHEST));
    }

    /**
     * @param list<int> $numbers
     *
     * @return iterable<SaleScenario> the same scenario, one step further each time
     */
    private static function afterEachStep(array $numbers): iterable
    {
        $scenario = new SaleScenario();
        foreach ($numbers as $number) {
            $scenario->play(SaleStep::withFault($number));

            yield $scenario;
        }
    }

    /**
     * @param list<int> $numbers
     */
    private static function assertSalePricesWereAskedFor(array $numbers): void
    {
        foreach (self::afterEachStep($numbers) as $scenario) {
            foreach (SaleSku::cases() as $sku) {
                self::assertContains(
                    $scenario->system->shop->product->price($sku)->sale,
                    [null, 0.0, ...$scenario->askedSalePrices[$sku->value] ?? []],
                    "{$sku->name} has a sale price no step asked for {$scenario->story()}",
                );
            }
        }
    }

    /**
     * @param list<int> $numbers
     */
    private static function assertBasePricesAreTheLastOnesSet(array $numbers): void
    {
        foreach (self::afterEachStep($numbers) as $scenario) {
            self::assertSame(
                $scenario->basePrices,
                \array_map(static fn(SkuPrice $price): ?float => $price->base, $scenario->system->shop->product->prices),
                $scenario->story(),
            );
        }
    }

    /**
     * @param list<int> $numbers
     */
    private static function assertOtherCategoriesStay(array $numbers): void
    {
        foreach (self::afterEachStep($numbers) as $scenario) {
            self::assertSame(
                self::sorted($scenario->otherCategories),
                self::sorted(\array_diff($scenario->system->shop->product->categoryIds, [SaleSystem::SALE_CATEGORY])),
                $scenario->story(),
            );
        }
    }

    /**
     * @param list<int> $numbers
     */
    private static function assertCategoryMatchesPrice(array $numbers): void
    {
        $scenario = new SaleScenario();
        foreach ($numbers as $number) {
            $scenario->play(SaleStep::withFault($number));
        }

        $scenario->system->settle();

        $product = $scenario->system->shop->product;
        self::assertSame($product->onSaleSkus() !== [], $product->isInCategory(SaleSystem::SALE_CATEGORY), $scenario->story());
    }

    /**
     * @param list<int> $numbers
     */
    private static function assertChecksEndOnlyExpiredSales(array $numbers): void
    {
        $scenario = new SaleScenario();
        foreach ($numbers as $number) {
            $step = SaleStep::withoutFault($number);
            if ($step->kind === SaleStepKind::CheckExpiredSales) {
                self::assertCheckEndsOnlyAnExpiredSale($scenario, $step);
            } else {
                $scenario->play($step);
            }
        }
    }

    private static function assertCheckEndsOnlyAnExpiredSale(SaleScenario $scenario, SaleStep $check): void
    {
        // intentional: the daily check runs long after the queue has copied a saved end date to ShopWired.
        $scenario->system->settle();
        $onSaleBefore = $scenario->system->shop->product->onSaleSkus();

        $scenario->play($check);

        self::assertSame(
            $scenario->isPastEndDate() ? [] : $onSaleBefore,
            $scenario->system->shop->product->onSaleSkus(),
            $scenario->story(),
        );
    }

    /**
     * @param array<int> $categoryIds
     *
     * @return list<int>
     */
    private static function sorted(array $categoryIds): array
    {
        \sort($categoryIds);

        return $categoryIds;
    }
}
