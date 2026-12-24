<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * One product as it starts and the changes then made to it, by staff in ShopWired or by alz-core. Each step changes one filter
 * slot or some custom fields. An alz-core update goes through its faulty tries before a healthy one, and another filter job
 * can start between a filter update's read and write. Shrinks by dropping one part at a time.
 *
 * @phpstan-import-type Filters from ShopProduct
 * @phpstan-import-type Fields from ShopProduct
 * @phpstan-import-type FieldValue from ShopProduct
 * @phpstan-import-type FilterChange from ShopProduct
 * @phpstan-import-type FieldChanges from ShopProduct
 * @phpstan-type Step array{byStaff: bool, change: array{filter: FilterChange}|array{fields: FieldChanges}, overlap: FilterChange|null, faults: list<value-of<UpdateFault>>}
 * @phpstan-type History array{filters: Filters, fields: Fields, steps: list<Step>}
 *
 * @implements Generator<History>
 */
final readonly class ProductUpdateSteps implements Generator
{
    private const int MOST_STEPS = 6;

    private const int MOST_FAULTY_TRIES = 2;

    private const int MOST_SLOT_VALUES = 3;

    /** Few enough for two changes to meet often in one slot. */
    private const array SLOTS = [1, 2, 11, 14, 15, 25];

    private const array SLOT_VALUES = [
        'On Sale', 'On sale', 'ON SALE', 'Free Delivery', 'free delivery', 'Clearance', 'Yes', '4', 'Möbel & Türen', 'MÖBEL & TÜREN',
    ];

    private const array FIELD_NAMES = ['sale_date_end', 'custom_label_0', 'custom_label_1', 'free_delivery', 'average_rating', 'related_products'];

    /** A field whose name is a number can be in ShopWired, but alz-core refuses to save one. */
    private const string NUMERIC_FIELD_NAME = '2024';

    private const array FIELD_VALUES = [
        '', '0', 'high', '4.5', '2026-12-31', 'Ends "soon" / £5 off', true, false, ['Red', 'Blue'], [], [812, 7],
    ];

    /**
     * @return GeneratedValueSingle<History>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $filters = [];
        foreach (self::SLOTS as $slot) {
            if (self::oneIn(2, $rand)) {
                $filters[$slot] = self::slotValues($rand);
            }
        }

        $fields = [];
        foreach ([...self::FIELD_NAMES, self::NUMERIC_FIELD_NAME] as $name) {
            if (self::oneIn(2, $rand)) {
                $fields[$name] = self::pick(self::FIELD_VALUES, $rand);
            }
        }

        $steps = [];
        for ($left = $rand->rand(1, self::MOST_STEPS); $left > 0; --$left) {
            $steps[] = self::step($rand);
        }

        return GeneratedValueSingle::fromJustValue(['filters' => $filters, 'fields' => $fields, 'steps' => $steps]);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<History>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var History $history */
        $history = $element->unbox();

        $options = [];
        foreach ($history['steps'] as $place => $step) {
            $options[] = [...$history, 'steps' => \array_values(\array_diff_key($history['steps'], [$place => true]))];
            foreach (self::simplerSteps($step) as $simpler) {
                $options[] = [...$history, 'steps' => \array_values(\array_replace($history['steps'], [$place => $simpler]))];
            }
        }
        foreach (\array_keys($history['filters']) as $slot) {
            $options[] = [...$history, 'filters' => \array_diff_key($history['filters'], [$slot => true])];
        }
        foreach (\array_keys($history['fields']) as $name) {
            $options[] = [...$history, 'fields' => \array_diff_key($history['fields'], [$name => true])];
        }

        // intentional: Eris skips an option that loosely equals the input, as '' does null, so each carries its exact text.
        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromValueAndInput($option, \json_encode($option, JSON_THROW_ON_ERROR)),
            $options,
        ));
    }

    /**
     * @return Step
     */
    private static function step(RandomRange $rand): array
    {
        $byStaff = self::oneIn(3, $rand);
        $changesFilter = self::oneIn(2, $rand);

        $faults = [];
        for ($left = $byStaff ? 0 : $rand->rand(0, self::MOST_FAULTY_TRIES); $left > 0; --$left) {
            $faults[] = self::pick(UpdateFault::cases(), $rand)->value;
        }

        return [
            'byStaff' => $byStaff,
            'change' => $changesFilter ? ['filter' => self::filterChange($rand)] : ['fields' => self::fieldChanges($rand)],
            'overlap' => $changesFilter && ! $byStaff && self::oneIn(2, $rand) ? self::filterChange($rand) : null,
            'faults' => $faults,
        ];
    }

    /**
     * @return FilterChange
     */
    private static function filterChange(RandomRange $rand): array
    {
        return [
            'slot' => self::pick(self::SLOTS, $rand),
            'kind' => self::pick(FilterChangeKind::cases(), $rand)->value,
            'values' => self::slotValues($rand),
        ];
    }

    /**
     * @return FieldChanges
     */
    private static function fieldChanges(RandomRange $rand): array
    {
        $changes = [self::pick(self::FIELD_NAMES, $rand) => self::pick([null, ...self::FIELD_VALUES], $rand)];
        foreach (self::FIELD_NAMES as $name) {
            if (self::oneIn(4, $rand)) {
                $changes[$name] = self::oneIn(3, $rand) ? null : self::pick(self::FIELD_VALUES, $rand);
            }
        }

        return $changes;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function slotValues(RandomRange $rand): array
    {
        $values = [self::pick(self::SLOT_VALUES, $rand)];
        for ($left = $rand->rand(0, self::MOST_SLOT_VALUES - 1); $left > 0; --$left) {
            $values[] = self::pick(self::SLOT_VALUES, $rand);
        }

        return $values;
    }

    /**
     * @param Step $step
     *
     * @return list<Step>
     */
    private static function simplerSteps(array $step): array
    {
        $simpler = $step['overlap'] === null ? [] : [[...$step, 'overlap' => null]];
        foreach (\array_keys($step['faults']) as $try) {
            $simpler[] = [...$step, 'faults' => \array_values(\array_diff_key($step['faults'], [$try => true]))];
        }
        foreach (\array_keys($step['change']['fields'] ?? []) as $name) {
            $fewer = \array_diff_key($step['change']['fields'] ?? [], [$name => true]);
            if ($fewer !== []) {
                $simpler[] = [...$step, 'change' => ['fields' => $fewer]];
            }
        }

        return $simpler;
    }

    /**
     * @template T
     *
     * @param non-empty-array<T> $options
     *
     * @return T
     */
    private static function pick(array $options, RandomRange $rand): mixed
    {
        $choices = \array_values($options);

        return $choices[$rand->rand(0, \count($choices) - 1)] ?? $choices[0];
    }

    private static function oneIn(int $times, RandomRange $rand): bool
    {
        return $rand->rand(1, $times) === 1;
    }
}
