<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: a sync stores the platform's product spend rows for the range unchanged, replacing what was stored for it one fetch
 * window at a time.
 *
 * @phpstan-import-type History from SpendHistory
 * @phpstan-import-type Sync from SpendHistory
 */
#[CoversNothing]
final class AdProductSpendProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function stored_spend_matches_the_platform_however_often_days_are_restated_and_syncs_stop(): void
    {
        $this->property(self::assertStoredSpendMatches(...), new SpendHistory());
    }

    /**
     * @param History $history
     */
    private static function assertStoredSpendMatches(array $history): void
    {
        $world = new SpendSyncWorld($history['windowDays']);

        foreach ($history['steps'] as $number => $step) {
            if (\array_key_exists('fault', $step)) {
                self::assertSyncKeepsTheRule($world, $step, "sync at step {$number}");
            } else {
                $world->restate($step);
            }
        }
    }

    /**
     * @param Sync $step
     */
    private static function assertSyncKeepsTheRule(SpendSyncWorld $world, array $step, string $name): void
    {
        $platform = AdPlatform::from($step['platform']);
        $other = $platform === AdPlatform::Google ? AdPlatform::Bing : AdPlatform::Google;
        $before = $world->table->rowsOf($platform);
        $othersBefore = $world->table->rowsOf($other)->toArray();

        $finished = $world->sync($step);

        self::assertNotSame($world->wasStopped(), $finished, "The {$name} hid that it was stopped");

        $shown = $world->platform($platform)->shown;
        $stored = $world->table->rowsOf($platform);
        $expected = $finished
            ? self::withWindow($before, $shown, SpendCalendar::date($step['firstDay']), SpendCalendar::date($step['lastDay']))
            : self::withWindowsSaved($before, $shown, $stored, $world->platform($platform)->fetched);

        self::assertSame($expected->toArray(), $stored->toArray(), "Stored {$platform->value} spend after the {$name}");
        self::assertSame($othersBefore, $world->table->rowsOf($other)->toArray(), "Stored {$other->value} spend after the {$name}");
    }

    /**
     * A stopped sync may have saved any window it fetched, but only whole.
     *
     * @param list<array{from: string, to: string}> $fetched
     */
    private static function withWindowsSaved(SpendRows $before, SpendRows $shown, SpendRows $stored, array $fetched): SpendRows
    {
        $expected = $before;
        foreach ($fetched as ['from' => $from, 'to' => $to]) {
            if ($stored->between($from, $to)->toArray() === $shown->between($from, $to)->toArray()) {
                $expected = self::withWindow($expected, $shown, $from, $to);
            }
        }

        return $expected;
    }

    private static function withWindow(SpendRows $rows, SpendRows $shown, string $from, string $to): SpendRows
    {
        return $rows->outside($from, $to)->and($shown->between($from, $to));
    }
}
