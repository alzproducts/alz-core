<?php

declare(strict_types=1);

namespace Tests\Advanced\Linnworks;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * Stock items with their supplier rows as Linnworks holds them, and the new cost price of each item the batch names. At least
 * one item is named. Shrinks by dropping an item or a row, or by clearing one field, at a time.
 *
 * @phpstan-type SupplierRow array<string, string|int|float|bool|null>
 * @phpstan-type StockItem array{sku: string, id: string, isInLinnworks: bool, newPence: int|null, rows: list<SupplierRow>}
 *
 * @implements Generator<list<StockItem>>
 */
final readonly class StockItemList implements Generator
{
    public const array FIELDS = [
        'StockItemId', 'StockItemIntId', 'SupplierID', 'Supplier', 'Code', 'SupplierBarcode', 'PurchasePrice', 'IsDefault',
        'LeadTime', 'SupplierCurrency', 'MinPrice', 'MaxPrice', 'AveragePrice', 'AverageLeadTime', 'SupplierMinOrderQty', 'SupplierPackSize',
    ];

    public const array SUPPLIER_IDS = [
        'acme' => 'a0000000-0000-4000-8000-00000000000a',
        'Acme' => 'b0000000-0000-4000-8000-00000000000b',
        'Acme Ltd' => 'c0000000-0000-4000-8000-00000000000c',
    ];

    private const array OPTIONAL_FIELDS = [
        'StockItemIntId', 'Code', 'SupplierBarcode', 'LeadTime', 'SupplierCurrency', 'MinPrice', 'MaxPrice', 'AveragePrice',
        'AverageLeadTime', 'SupplierMinOrderQty', 'SupplierPackSize',
    ];

    /** Each gives another SKU for every item number, and a different one from the others. */
    private const array SKU_FORMATS = ['%d', '0%d', '1e%d', 'SKU-%d', 'É/%d +&'];

    private const array TEXTS = [null, '', '0', ' ', 'null', '5012345678900', '007', 'AB-12', "Łódź \"5'\" & Co\\"];

    private const array CURRENCIES = [null, '', 'GBP', 'EUR'];

    private const int MOST_ITEMS = 4;

    private const int MOST_PENCE = 10_000_000;

    /**
     * @return GeneratedValueSingle<list<StockItem>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $items = [];
        for ($number = $rand->rand(1, self::MOST_ITEMS); $number > 0; --$number) {
            $items[] = self::item($rand, $number, isNamed: $items === [] || $rand->rand(0, 2) > 0);
        }

        return GeneratedValueSingle::fromJustValue($items);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<StockItem>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var list<StockItem> $items */
        $items = $element->unbox();

        $smaller = [];
        foreach ($items as $index => $item) {
            $smaller[] = \array_values(\array_diff_key($items, [$index => true]));
            foreach (self::simplerItems($item) as $simpler) {
                $smaller[] = \array_values(\array_replace($items, [$index => $simpler]));
            }
        }

        $named = \array_filter(
            $smaller,
            /** @param list<StockItem> $option */
            static fn(array $option): bool => \array_any($option, static fn(array $item): bool => $item['newPence'] !== null),
        );

        // intentional: Eris skips an option that loosely equals the input, as null does 0 and '', so each carries its exact text.
        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromValueAndInput($option, \json_encode($option, JSON_THROW_ON_ERROR)),
            \array_values($named),
        ));
    }

    /**
     * @return StockItem
     */
    private static function item(RandomRange $rand, int $number, bool $isNamed): array
    {
        $id = \sprintf('d%07d-0000-4000-8000-00000000000d', $number);
        $isInLinnworks = $rand->rand(0, 5) > 0;

        $rows = [];
        foreach (\array_keys(self::SUPPLIER_IDS) as $supplier) {
            if ($isInLinnworks && $rand->rand(0, 3) > 0) {
                $rows[] = self::row($rand, $id, $supplier);
            }
        }

        return [
            'sku' => \sprintf(self::oneOf($rand, self::SKU_FORMATS), $number),
            'id' => $id,
            'isInLinnworks' => $isInLinnworks,
            'newPence' => $isNamed ? $rand->rand(0, self::MOST_PENCE) : null,
            'rows' => $rows,
        ];
    }

    /**
     * @param key-of<self::SUPPLIER_IDS> $supplier
     *
     * @return SupplierRow
     */
    private static function row(RandomRange $rand, string $id, string $supplier): array
    {
        return [
            'StockItemId' => $id,
            // intentional: never 0, which the code sends back as no id; whether Linnworks tells the two apart is not known.
            'StockItemIntId' => $rand->rand(0, 3) > 0 ? $rand->rand(1, 99_999) : null,
            'SupplierID' => self::SUPPLIER_IDS[$supplier],
            'Supplier' => $supplier,
            'Code' => self::oneOf($rand, self::TEXTS),
            'SupplierBarcode' => self::oneOf($rand, self::TEXTS),
            'PurchasePrice' => $rand->rand(0, self::MOST_PENCE) / 10_000,
            'IsDefault' => $rand->rand(0, 1) === 1,
            'LeadTime' => self::optional($rand, 365),
            'SupplierCurrency' => self::oneOf($rand, self::CURRENCIES),
            // intentional: whole pence only until COR-553 is fixed, as a third decimal is rounded off on its way back.
            'MinPrice' => self::fraction($rand, self::MOST_PENCE, 100),
            'MaxPrice' => self::fraction($rand, self::MOST_PENCE, 100),
            'AveragePrice' => self::fraction($rand, self::MOST_PENCE, 100),
            'AverageLeadTime' => self::fraction($rand, 100_000, 1000),
            'SupplierMinOrderQty' => self::optional($rand, 5000),
            'SupplierPackSize' => self::optional($rand, 500),
        ];
    }

    /**
     * @param StockItem $item
     *
     * @return list<StockItem>
     */
    private static function simplerItems(array $item): array
    {
        $simpler = [];
        foreach ($item['rows'] as $index => $row) {
            $simpler[] = [...$item, 'rows' => \array_values(\array_diff_key($item['rows'], [$index => true]))];
            foreach (self::OPTIONAL_FIELDS as $field) {
                if ($row[$field] !== null) {
                    $simpler[] = [...$item, 'rows' => \array_values(\array_replace($item['rows'], [$index => [...$row, $field => null]]))];
                }
            }
        }
        if ($item['newPence'] !== null && $item['newPence'] > 0) {
            $simpler[] = [...$item, 'newPence' => 0];
            $simpler[] = [...$item, 'newPence' => \intdiv($item['newPence'], 2)];
        }

        return $simpler;
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $choices
     *
     * @return T
     */
    private static function oneOf(RandomRange $rand, array $choices): mixed
    {
        return $choices[$rand->rand(0, \count($choices) - 1)] ?? $choices[0];
    }

    /**
     * @param positive-int $parts to one whole
     */
    private static function fraction(RandomRange $rand, int $mostParts, int $parts): int|float|null
    {
        $value = self::optional($rand, $mostParts);

        return $value === null ? null : $value / $parts;
    }

    private static function optional(RandomRange $rand, int $highest): ?int
    {
        return match ($rand->rand(0, 3)) {
            0 => null,
            1 => 0,
            default => $rand->rand(0, $highest),
        };
    }
}
