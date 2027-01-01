<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * What happens to both platforms' spend in order: a platform restates one product's day, or a sync runs and may stop on the way.
 * Shrinks by dropping or simplifying one step at a time.
 *
 * @phpstan-import-type Spend from SpendRows
 * @phpstan-type Restated array{platform: value-of<AdPlatform>, day: int, campaignId: int, item: string, lines: list<Spend>}
 * @phpstan-type Sync array{platform: value-of<AdPlatform>, firstDay: int, lastDay: int, fault: int, windowsBefore: int}
 * @phpstan-type History array{windowDays: int<1, max>, steps: list<Restated|Sync>}
 *
 * @implements Generator<History>
 */
final readonly class SpendHistory implements Generator
{
    private const int MOST_STEPS = 16;

    private const int MOST_WINDOW_DAYS = 4;

    private const int MOST_LINES = 3;

    private const array CAMPAIGNS = [7, 23_000_000_001];

    /** Blank for spend with no product, and ids a CSV must quote. */
    private const array ITEMS = ['', 'ABC-1', 'abc-1', '1001', 'X,"2"|7'];

    /**
     * @return GeneratedValueSingle<History>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $steps = [];
        $stated = [];
        for ($left = $rand->rand(1, self::MOST_STEPS); $left > 0; --$left) {
            $platform = $rand->rand(0, 1) === 0 ? AdPlatform::Google : AdPlatform::Bing;
            if ($rand->rand(0, 2) === 0) {
                $steps[] = self::sync($rand, $platform);

                continue;
            }

            $step = self::restated($rand, $platform);
            // intentional: half the time a product day already stated, as few drops would otherwise meet a stored one.
            if ($stated !== [] && $rand->rand(0, 1) === 0) {
                $step = [...$stated[$rand->rand(0, \count($stated) - 1)] ?? $step, 'lines' => $step['lines']];
            }
            $stated[] = $step;
            $steps[] = $step;
        }

        return GeneratedValueSingle::fromJustValue(['windowDays' => \max(1, $rand->rand(1, self::MOST_WINDOW_DAYS)), 'steps' => $steps]);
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

        $shorter = [];
        $simpler = [];
        foreach ($history['steps'] as $place => $step) {
            $shorter[] = [...$history, 'steps' => \array_values(\array_diff_key($history['steps'], [$place => true]))];
            foreach (self::simplerSteps($step) as $option) {
                $simpler[] = [...$history, 'steps' => \array_values(\array_replace($history['steps'], [$place => $option]))];
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            [...$shorter, ...$simpler],
        ));
    }

    /**
     * @return Sync
     */
    private static function sync(RandomRange $rand, AdPlatform $platform): array
    {
        $firstDay = $rand->rand(0, SpendCalendar::LAST_DAY);
        $lastDay = $rand->rand($firstDay, SpendCalendar::LAST_DAY);

        return [
            'platform' => $platform->value,
            'firstDay' => $firstDay,
            'lastDay' => $lastDay,
            'fault' => \max(0, $rand->rand(-2, \count(SyncFault::cases()) - 1)),
            'windowsBefore' => $rand->rand(0, $lastDay - $firstDay),
        ];
    }

    /**
     * @return Restated
     */
    private static function restated(RandomRange $rand, AdPlatform $platform): array
    {
        $lines = [];
        for ($left = $rand->rand(0, self::MOST_LINES); $left > 0; --$left) {
            $lines[] = [
                // intentional: mostly whole pence, as Bing reports, and otherwise the millionths Google can charge.
                'micros' => $rand->rand(0, 2) === 0 ? $rand->rand(0, 900_000_000) : $rand->rand(0, 90_000) * 10_000,
                'clicks' => $rand->rand(0, 50),
                'impressions' => $rand->rand(0, 5_000),
            ];
        }

        return [
            'platform' => $platform->value,
            'day' => $rand->rand(0, SpendCalendar::LAST_DAY),
            'campaignId' => self::CAMPAIGNS[$rand->rand(0, \count(self::CAMPAIGNS) - 1)] ?? 7,
            'item' => self::ITEMS[$rand->rand(0, \count(self::ITEMS) - 1)] ?? '',
            'lines' => $lines,
        ];
    }

    /**
     * @param Restated|Sync $step
     *
     * @return list<Restated|Sync>
     */
    private static function simplerSteps(array $step): array
    {
        if (\array_key_exists('fault', $step)) {
            return [
                ...($step['fault'] === SyncFault::None->value ? [] : [[...$step, 'fault' => SyncFault::None->value]]),
                ...($step['lastDay'] === $step['firstDay'] ? [] : [[...$step, 'lastDay' => $step['lastDay'] - 1]]),
            ];
        }

        return \array_map(
            static fn(int $place): array => [...$step, 'lines' => \array_values(\array_diff_key($step['lines'], [$place => true]))],
            \array_keys($step['lines']),
        );
    }
}
