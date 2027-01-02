<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UpdateCostPriceBySupplier;

use App\Application\Catalog\Commands\CostPriceChangeCommand;
use App\Application\Catalog\Results\CostPriceUpdateResult;
use App\Application\Catalog\Results\FailedCostPriceUpdateResult;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use Webmozart\Assert\Assert;

final readonly class CostPriceBySupplierTransformer
{
    /**
     * @param array<string, list<ProductSupplier>> $suppliersBySku
     *
     * @return array<string, Money|null>
     */
    public static function localCosts(string $supplierName, array $suppliersBySku): array
    {
        return \array_map(
            static fn(array $suppliers): ?Money => \array_find(
                $suppliers,
                static fn(ProductSupplier $supplier): bool => $supplier->supplierName === $supplierName,
            )?->purchasePrice,
            $suppliersBySku,
        );
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     * @param array<string, Money|null> $localCosts
     *
     * @return array{list<UpdateCostPriceCommand>, list<Sku>} the commands still to run, and the SKUs whose cost is newer than the change
     */
    public static function partitionByNewerCost(array $commands, EarlierPrices $earlierCosts, array $localCosts): array
    {
        $ownCosts = [];
        foreach ($commands as $command) {
            $ownCosts[$command->sku->value][] = $command->costPrice;
        }

        $current = [];
        $newer = [];
        foreach ($commands as $command) {
            $sku = $command->sku->value;
            if ($earlierCosts->hasNewerPrice($command->sku, $localCosts[$sku] ?? null, $ownCosts[$sku] ?? [])) {
                $newer[] = $command->sku;
            } else {
                $current[] = $command;
            }
        }

        return [$current, $newer];
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     *
     * @return list<Sku>
     */
    public static function extractUniqueSkus(array $commands): array
    {
        $seen = [];
        $unique = [];

        foreach ($commands as $command) {
            $value = $command->sku->value;
            if (! isset($seen[$value])) {
                $seen[$value] = true;
                $unique[] = $command->sku;
            }
        }

        return $unique;
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     * @param array<string, Guid> $skuToGuid
     *
     * @return array{list<UpdateCostPriceCommand>, list<FailedCostPriceUpdateResult>}
     */
    public static function partitionByResolution(array $commands, array $skuToGuid): array
    {
        $resolved = [];
        $failures = [];

        foreach ($commands as $command) {
            if (isset($skuToGuid[$command->sku->value])) {
                $resolved[] = $command;
            } else {
                $failures[] = new FailedCostPriceUpdateResult($command->sku, 'SKU not found in Linnworks', stockItemId: null);
            }
        }

        return [$resolved, $failures];
    }

    /**
     * @param list<UpdateCostPriceCommand> $resolved
     * @param array<string, Guid> $skuToGuid
     *
     * @return list<Guid>
     */
    public static function extractStockItemGuids(array $resolved, array $skuToGuid): array
    {
        $seen = [];
        $guids = [];

        foreach ($resolved as $cmd) {
            $guid = $skuToGuid[$cmd->sku->value] ?? null;
            Assert::notNull($guid, "SKU {$cmd->sku->value} should be resolved at this point");

            if (! isset($seen[$guid->value])) {
                $seen[$guid->value] = true;
                $guids[] = $guid;
            }
        }

        return $guids;
    }

    /**
     * @param list<UpdateCostPriceCommand> $resolved
     * @param array<string, Guid> $skuToGuid
     * @param Guid $supplierGuid
     * @param array<string, list<StockItemSupplierStat>> $statsByStockItem
     *
     * @return array{list<StockItemSupplierStat>, list<FailedCostPriceUpdateResult>, array<string, StockItemSupplierStat>}
     */
    public static function mergeSupplierPrices(array $resolved, array $skuToGuid, Guid $supplierGuid, array $statsByStockItem): array
    {
        $merged = [];
        $failures = [];
        $matchedStatBySku = [];
        foreach ($resolved as $cmd) {
            $stockItemGuid = $skuToGuid[$cmd->sku->value] ?? null;
            Assert::notNull($stockItemGuid, "SKU {$cmd->sku->value} should be resolved at this point");
            $matchingStat = self::findMatchingStat($statsByStockItem, $stockItemGuid, $supplierGuid);
            if ($matchingStat === null) {
                $failures[] = new FailedCostPriceUpdateResult($cmd->sku, 'Supplier stat not found in Linnworks', $stockItemGuid);
            } else {
                $matchedStatBySku[$cmd->sku->value] = $matchingStat;
                $merged[] = $matchingStat->withPurchasePrice($cmd->costPrice);
            }
        }

        return [$merged, $failures, $matchedStatBySku];
    }

    /**
     * @param array<string, list<StockItemSupplierStat>> $statsByStockItem
     */
    private static function findMatchingStat(
        array $statsByStockItem,
        Guid $stockItemGuid,
        Guid $supplierGuid,
    ): ?StockItemSupplierStat {
        $stats = $statsByStockItem[\mb_strtolower($stockItemGuid->value)] ?? [];

        return \array_find($stats, static fn(StockItemSupplierStat $s): bool => $s->supplierId->equals($supplierGuid));
    }

    /**
     * @param list<UpdateCostPriceCommand> $resolved
     * @param array<string, Guid> $skuToGuid
     *
     * @return list<FailedCostPriceUpdateResult>
     */
    public static function buildApiFailures(array $resolved, string $error, array $skuToGuid = []): array
    {
        return \array_map(
            static fn(UpdateCostPriceCommand $cmd): FailedCostPriceUpdateResult => new FailedCostPriceUpdateResult(
                $cmd->sku,
                $error,
                $skuToGuid[$cmd->sku->value] ?? null,
            ),
            $resolved,
        );
    }

    /**
     * @return array<string, true>
     */
    private static function buildFailedSkuLookup(CostPriceUpdateResult $result): array
    {
        $failedSkus = [];

        foreach ($result->failures as $failure) {
            $failedSkus[$failure->sku->value] = true;
        }

        return $failedSkus;
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     *
     * @return array<string, float>
     */
    public static function buildSucceededPriceMap(array $commands, CostPriceUpdateResult $result): array
    {
        return \array_map(
            static fn(UpdateCostPriceCommand $command): float => $command->costPrice->toNet(),
            self::lastCommandPerSku($commands, self::buildFailedSkuLookup($result)),
        );
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     *
     * @return list<CostPriceChangeCommand>
     */
    public static function buildChangeRecords(array $commands, LinnworksCostPriceWriteDTO $linnworksWrite): array
    {
        $failedSkus = self::buildFailedSkuLookup($linnworksWrite->result);
        $changes = [];
        foreach (self::lastCommandPerSku($commands, $failedSkus) as $sku => $command) {
            $stat = $linnworksWrite->previousStatBySku[$sku] ?? null;
            if ($stat === null || $stat->purchasePrice->roundedNetEquals($command->costPrice)) {
                continue;
            }
            $changes[] = new CostPriceChangeCommand(
                sku: $command->sku,
                supplierId: $stat->supplierId,
                supplierName: $stat->supplierName,
                oldPrice: $stat->purchasePrice,
                newPrice: $command->costPrice,
            );
        }

        return $changes;
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     * @param array<string, true> $failedSkus
     *
     * @return array<string, UpdateCostPriceCommand>
     */
    private static function lastCommandPerSku(array $commands, array $failedSkus): array
    {
        $bySku = [];
        foreach ($commands as $command) {
            if (! isset($failedSkus[$command->sku->value])) {
                $bySku[$command->sku->value] = $command;
            }
        }

        return $bySku;
    }
}
