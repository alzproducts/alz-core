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
        $expected = $before;
        foreach ($finished ? [self::range($step)] : self::windowsSaved($step, $world->platform($platform)->fetched) as ['from' => $from, 'to' => $to]) {
            $expected = $expected->outside($from, $to)->and($shown->between($from, $to));
        }

        self::assertSame($expected->toArray(), $stored->toArray(), "Stored {$platform->value} spend after the {$name}");
        self::assertSame($othersBefore, $world->table->rowsOf($other)->toArray(), "Stored {$other->value} spend after the {$name}");
    }

    /**
     * @param Sync $step
     *
     * @return array{from: string, to: string}
     */
    private static function range(array $step): array
    {
        return ['from' => SpendCalendar::date($step['firstDay']), 'to' => SpendCalendar::date($step['lastDay'])];
    }

    /**
     * One window at a time: each window a stopped sync fetched was saved, except one whose own save failed.
     *
     * @param Sync $step
     * @param list<array{from: string, to: string}> $fetched
     *
     * @return list<array{from: string, to: string}>
     */
    private static function windowsSaved(array $step, array $fetched): array
    {
        return SyncFault::from($step['fault']) === SyncFault::SaveFails ? \array_slice($fetched, 0, -1) : $fetched;
    }
}
