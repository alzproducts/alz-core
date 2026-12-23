<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Plays steps on one product and keeps what the shop should hold, worked out from the steps alone.
 */
final class SaleScenario
{
    /** Every sale price is below every base price, so no step asks for an invalid pair. All of them survive the VAT round trip. */
    private const int LOWEST_SALE_PENCE = 1200;

    private const int LOWEST_BASE_PENCE = 6000;

    private const int PRICE_STEP_PENCE = 60;

    private const int FIRST_ADDED_CATEGORY = 100;

    public readonly SaleSystem $system;

    /** @var array<string, float|null> by SaleSku value; null takes the parent's base price */
    public private(set) array $basePrices = [
        SaleSku::Parent->value => 90.0,
        SaleSku::InheritingVariation->value => null,
        SaleSku::PricedVariation->value => 75.0,
    ];

    /** @var array<string, list<float>> by SaleSku value */
    public private(set) array $askedSalePrices = [
        SaleSku::Parent->value => [],
        SaleSku::InheritingVariation->value => [],
        SaleSku::PricedVariation->value => [],
    ];

    /** @var list<int> every category but the sale category */
    public private(set) array $otherCategories = [11, 12];

    /** @var array<string, bool> by SaleSku value: whether the SKU's own sale price is set or cleared; a SKU missing here takes the parent's */
    private array $ownSales = [];

    private ?int $daysUntilEnd = null;

    /** @var list<string> */
    private array $played = [];

    public function __construct()
    {
        $this->system = new SaleSystem(new ProductState(
            \array_map(static fn(?float $base): SkuPrice => new SkuPrice($base), $this->basePrices),
            $this->otherCategories,
            [],
        ));
    }

    public function play(SaleStep $step): void
    {
        $this->played[] = $step->describe();
        $this->system->shop->failWith($step->fault, $step->refusedSku);

        match ($step->kind) {
            SaleStepKind::StartSale => $this->startSale($step),
            SaleStepKind::ChangeEndDate => $this->changeEndDate($step),
            SaleStepKind::ChangeBasePrices => $this->changeBasePrices($step),
            SaleStepKind::AddShopCategory => $this->addShopCategory($step),
            SaleStepKind::RunQueuedJob => $this->system->runQueuedJob($step->amount),
            SaleStepKind::CheckExpiredSales => $this->checkExpiredSales(),
            SaleStepKind::RefreshLocalCopy => $this->system->refreshLocalCopy(),
            SaleStepKind::LetADayPass => $this->letADayPass(),
        };

        $this->system->shop->recover();
    }

    /**
     * @return list<SaleSku> right only when no step had a fault
     */
    public function expectedOnSaleSkus(): array
    {
        return \array_values(\array_filter(
            SaleSku::cases(),
            fn(SaleSku $sku): bool => $this->ownSales[$sku->value] ?? $this->ownSales[SaleSku::Parent->value] ?? false,
        ));
    }

    public function story(): string
    {
        return "after:\n" . \implode("\n", $this->played);
    }

    private function startSale(SaleStep $step): void
    {
        $commands = [];
        foreach ($step->skus as $place => $sku) {
            $price = self::price(self::LOWEST_SALE_PENCE, $step->amount + $place);
            $this->askedSalePrices[$sku->value][] = $price;
            $this->ownSales[$sku->value] = true;
            $commands[] = new UpdatePriceCommand(Sku::fromTrusted($sku->value), salePrice: Money::inclusive($price));
        }

        $this->system->savePrices($commands, $this->settings($step));
    }

    /**
     * Saves the form as the user sees it: each SKU on sale at its current sale price, with a new end date.
     */
    private function changeEndDate(SaleStep $step): void
    {
        $commands = [];
        foreach ($this->system->localCopy->product->onSaleSkus() as $sku) {
            $price = (float) $this->system->localCopy->product->salePrice($sku);
            $commands[] = new UpdatePriceCommand(Sku::fromTrusted($sku->value), salePrice: Money::inclusive($price));
        }

        if ($commands !== []) {
            $this->system->savePrices($commands, $this->settings($step));
        }
    }

    private function checkExpiredSales(): void
    {
        $this->system->checkExpiredSales();

        if ($this->daysUntilEnd !== null && $this->daysUntilEnd < 0) {
            foreach ($this->expectedOnSaleSkus() as $sku) {
                $this->ownSales[$sku->value] = false;
            }
        }
    }

    private function changeBasePrices(SaleStep $step): void
    {
        $price = self::price(self::LOWEST_BASE_PENCE, $step->amount);
        $commands = [];

        foreach ($step->skus as $sku) {
            // intentional: a base price of its own would stop this variation inheriting one.
            if ($sku === SaleSku::InheritingVariation) {
                continue;
            }

            $commands[] = new UpdatePriceCommand(Sku::fromTrusted($sku->value), price: Money::inclusive($price));
            if ($step->reachesBasePriceOf($sku)) {
                $this->basePrices[$sku->value] = $price;
            }
        }

        if ($commands !== []) {
            $this->system->savePrices($commands);
        }
    }

    private function addShopCategory(SaleStep $step): void
    {
        $category = self::FIRST_ADDED_CATEGORY + $step->amount;
        $shop = $this->system->shop;

        if (! $shop->product->isInCategory($category)) {
            $this->otherCategories[] = $category;
            $shop->addCategory($category);
        }
    }

    private function letADayPass(): void
    {
        $this->system->letADayPass();
        $this->daysUntilEnd = $this->daysUntilEnd === null ? null : $this->daysUntilEnd - 1;
    }

    private function settings(SaleStep $step): SaleSettings
    {
        $this->daysUntilEnd = $step->daysUntilEnd;

        return new SaleSettings(
            'Sale',
            saleEndDate: $step->daysUntilEnd === null
                ? null
                : new DateTimeImmutable('today', new DateTimeZone(SaleSettings::DATE_TIMEZONE))->modify("+{$step->daysUntilEnd} days"),
        );
    }

    private static function price(int $lowestPence, int $amount): float
    {
        return ($lowestPence + self::PRICE_STEP_PENCE * $amount) / 100;
    }
}
