<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use Eris\Generators;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class StockSyncProperties extends AbstractPropertyTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: StockClient logs an unreadable reply through the facade, and no application runs here.
        Log::swap(new NullLogger());
    }

    #[Override]
    protected function tearDown(): void
    {
        Log::clearResolvedInstances();

        parent::tearDown();
    }

    #[Test]
    public function one_clean_full_sync_makes_the_shop_match_linnworks(): void
    {
        $this->property(
            self::assertACleanFullSyncCatchesUp(...),
            Generators::seq(WholeNumber::between(0, StockSyncStep::LAST)),
        );
    }

    #[Test]
    public function the_changes_sync_alone_catches_up_after_failed_pushes(): void
    {
        $this->property(
            self::assertACleanChangesSyncCatchesUp(...),
            Generators::seq(WholeNumber::between(0, StockSyncStep::LAST_WITHOUT_FULL_SYNC)),
        );
    }

    #[Test]
    public function a_refused_batch_is_never_recorded_as_pushed(): void
    {
        $this->property(
            self::assertTheLocalCopyFollowsTheShop(...),
            Generators::seq(WholeNumber::between(0, StockSyncStep::LAST)),
        );
    }

    /**
     * @param list<int> $history
     */
    private static function assertACleanFullSyncCatchesUp(array $history): void
    {
        self::assertACleanSyncCatchesUp($history, full: true);
    }

    /**
     * @param list<int> $history
     */
    private static function assertACleanChangesSyncCatchesUp(array $history): void
    {
        self::assertACleanSyncCatchesUp($history, full: false);
    }

    /**
     * @param list<int> $history
     */
    private static function assertACleanSyncCatchesUp(array $history, bool $full): void
    {
        $world = new StockSyncWorld();
        foreach ($history as $step) {
            StockSyncStep::applyWithAnyFailure($step, $world);
        }

        $world->sync($full);

        self::assertSame($world->linnworks->stock(), $world->shop->stock());
    }

    /**
     * @param list<int> $history
     */
    private static function assertTheLocalCopyFollowsTheShop(array $history): void
    {
        $world = new StockSyncWorld();
        foreach ($history as $step) {
            StockSyncStep::applyWithRefusalsOnly($step, $world);

            self::assertSame($world->shop->stock(), $world->local->stock());
        }
    }
}
