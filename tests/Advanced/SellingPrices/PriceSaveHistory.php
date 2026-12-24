<?php

declare(strict_types=1);

namespace Tests\Advanced\SellingPrices;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * One product's prices and the price saves staff then make, each with the faulty tries it goes through before a healthy one.
 * Prices are in gross pence. In a change, null leaves a price as it is and a sale price of 0 takes it off. Shrinks by dropping
 * or simplifying one part at a time.
 *
 * @phpstan-import-type SkuPrice from ShopPrices
 * @phpstan-type Change array{sku: string, price: int|null, sale: int|null}
 * @phpstan-type SaveTry array{batches: list<int>, readBackFails: bool, webhookFollows: bool}
 * @phpstan-type Save array{changes: non-empty-list<Change>, unknownSku: string|null, tries: list<SaveTry>}
 * @phpstan-type History array{prices: non-empty-list<SkuPrice>, saves: list<Save>}
 *
 * @implements Generator<History>
 */
final readonly class PriceSaveHistory implements Generator
{
    private const int MOST_SAVES = 4;

    /** UpdateSellingPriceBatchJob makes four tries, and the last one here is healthy. */
    private const int MOST_FAULTY_TRIES = 3;

    /** Few enough for a save to ask often for a price the product already has or had. */
    private const array COMMON_NET_PENCE = [500, 833, 1000, 1250, 2499];

    private const int MOST_NET_PENCE = 1_000_000;

    /**
     * @return GeneratedValueSingle<History>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $price = self::price($rand);
        $prices = [['price' => $price, 'sale' => self::startingSale($rand, $price)]];
        for ($variations = $rand->rand(0, \count(ShopPrices::SKUS) - 1); $variations > 0; --$variations) {
            $own = $rand->rand(0, 1) === 0 ? null : self::price($rand);
            $prices[] = ['price' => $own, 'sale' => self::startingSale($rand, $own ?? $price)];
        }

        $saves = [];
        for ($left = $rand->rand(1, self::MOST_SAVES); $left > 0; --$left) {
            $saves[] = self::save($rand, new ShopPrices($prices)->skus());
        }

        return GeneratedValueSingle::fromJustValue(['prices' => $prices, 'saves' => $saves]);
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
        foreach (self::eachWithout($history['saves']) as $saves) {
            $options[] = [...$history, 'saves' => $saves];
        }
        foreach ($history['saves'] as $place => $save) {
            foreach (self::simplerSaves($save) as $simpler) {
                $options[] = [...$history, 'saves' => \array_values(\array_replace($history['saves'], [$place => $simpler]))];
            }
        }
        if (\count($history['prices']) > 1) {
            $options[] = self::withoutLastVariation($history);
        }
        foreach ($history['prices'] as $place => $price) {
            if ($price['sale'] !== null) {
                $options[] = [...$history, 'prices' => \array_values(\array_replace($history['prices'], [$place => [...$price, 'sale' => null]]))];
            }
        }

        // intentional: Eris skips an option that loosely equals the input, as null does 0, so each carries its exact text.
        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromValueAndInput($option, \json_encode($option, JSON_THROW_ON_ERROR)),
            $options,
        ));
    }

    /**
     * @param non-empty-list<string> $skus
     *
     * @return Save
     */
    private static function save(RandomRange $rand, array $skus): array
    {
        $always = $rand->rand(0, \count($skus) - 1);
        $changes = [];
        foreach ($skus as $place => $sku) {
            if ($place === $always || $rand->rand(0, 2) === 0) {
                $changes[] = self::change($rand, $sku);
            }
        }

        $tries = [];
        for ($left = $rand->rand(0, self::MOST_FAULTY_TRIES); $left > 0; --$left) {
            $tries[] = [
                'batches' => [self::batchFault($rand), self::batchFault($rand)],
                'readBackFails' => $rand->rand(0, 2) === 0,
                'webhookFollows' => $rand->rand(0, 1) === 0,
            ];
        }

        $unknown = $rand->rand(0, 5) === 0 ? $skus[$rand->rand(0, \count($skus) - 1)] ?? null : null;

        /** @var non-empty-list<Change> $changes */
        return ['changes' => $changes, 'unknownSku' => $unknown, 'tries' => $tries];
    }

    /**
     * @return Change
     */
    private static function change(RandomRange $rand, string $sku): array
    {
        $price = self::price($rand);

        return match ($rand->rand(0, 4)) {
            0 => ['sku' => $sku, 'price' => $price, 'sale' => null],
            1 => ['sku' => $sku, 'price' => $price, 'sale' => 0],
            2 => ['sku' => $sku, 'price' => $price, 'sale' => self::salePriceBelow($rand, $price)],
            3 => ['sku' => $sku, 'price' => null, 'sale' => 0],
            default => ['sku' => $sku, 'price' => null, 'sale' => self::salePriceBelow($rand, $price)],
        };
    }

    private static function batchFault(RandomRange $rand): int
    {
        return \max(0, $rand->rand(-1, \count(BatchFault::cases()) - 1));
    }

    private static function startingSale(RandomRange $rand, int $price): ?int
    {
        return match ($rand->rand(0, 3)) {
            0 => 0,
            1 => self::salePriceBelow($rand, $price),
            default => null,
        };
    }

    private static function price(RandomRange $rand): int
    {
        return self::gross($rand->rand(0, 2) === 0
            ? $rand->rand(2, self::MOST_NET_PENCE)
            : self::COMMON_NET_PENCE[$rand->rand(0, \count(self::COMMON_NET_PENCE) - 1)] ?? 2);
    }

    private static function salePriceBelow(RandomRange $rand, int $price): int
    {
        $common = \array_filter(\array_map(self::gross(...), self::COMMON_NET_PENCE), static fn(int $sale): bool => $sale < $price);

        return $common === [] || $rand->rand(0, 2) === 0
            ? self::gross($rand->rand(1, ShopPrices::net($price) - 1))
            : \array_values($common)[$rand->rand(0, \count($common) - 1)] ?? 1;
    }

    /**
     * intentional: the save refuses a price that does not survive being changed to net and back; one made from net pence always does.
     */
    private static function gross(int $netPence): int
    {
        return \intdiv($netPence * 12 + 5, 10);
    }

    /**
     * @param Save $save
     *
     * @return list<Save>
     */
    private static function simplerSaves(array $save): array
    {
        return [
            ...\array_map(static fn(array $changes): array => [...$save, 'changes' => $changes], self::simplerChanges($save['changes'])),
            ...($save['unknownSku'] === null ? [] : [[...$save, 'unknownSku' => null]]),
            ...\array_map(static fn(array $tries): array => [...$save, 'tries' => $tries], self::simplerTries($save['tries'])),
        ];
    }

    /**
     * @param non-empty-list<Change> $changes
     *
     * @return list<non-empty-list<Change>>
     */
    private static function simplerChanges(array $changes): array
    {
        $simpler = \array_values(\array_filter(self::eachWithout($changes), static fn(array $fewer): bool => $fewer !== []));
        foreach ($changes as $place => $change) {
            if ($change['price'] !== null && $change['sale'] !== null) {
                $simpler[] = \array_values(\array_replace($changes, [$place => [...$change, 'sale' => null]]));
            }
        }

        return $simpler;
    }

    /**
     * @param list<SaveTry> $tries
     *
     * @return list<list<SaveTry>>
     */
    private static function simplerTries(array $tries): array
    {
        $simpler = self::eachWithout($tries);
        foreach ($tries as $place => $try) {
            foreach (self::calmerTries($try) as $calmer) {
                $simpler[] = \array_values(\array_replace($tries, [$place => $calmer]));
            }
        }

        return $simpler;
    }

    /**
     * @param SaveTry $try
     *
     * @return list<SaveTry>
     */
    private static function calmerTries(array $try): array
    {
        $calmer = [[...$try, 'readBackFails' => false], [...$try, 'webhookFollows' => false]];
        foreach (\array_keys($try['batches']) as $batch) {
            $calmer[] = [...$try, 'batches' => \array_values(\array_replace($try['batches'], [$batch => 0]))];
        }

        return \array_values(\array_filter($calmer, static fn(array $option): bool => $option !== $try));
    }

    /**
     * @param History $history
     *
     * @return History
     */
    private static function withoutLastVariation(array $history): array
    {
        $dropped = ShopPrices::SKUS[\count($history['prices']) - 1] ?? null;

        $saves = [];
        foreach ($history['saves'] as $save) {
            $changes = \array_values(\array_filter($save['changes'], static fn(array $change): bool => $change['sku'] !== $dropped));
            if ($changes !== []) {
                $saves[] = [...$save, 'changes' => $changes, 'unknownSku' => $save['unknownSku'] === $dropped ? null : $save['unknownSku']];
            }
        }

        /** @var non-empty-list<SkuPrice> $prices */
        $prices = \array_slice($history['prices'], 0, -1);

        return ['prices' => $prices, 'saves' => $saves];
    }

    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return list<list<T>>
     */
    private static function eachWithout(array $items): array
    {
        return \array_map(
            static fn(int $place): array => \array_values(\array_diff_key($items, [$place => true])),
            \array_keys($items),
        );
    }
}
