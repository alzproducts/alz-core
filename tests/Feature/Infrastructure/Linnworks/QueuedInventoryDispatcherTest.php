<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Inventory\UseCases\ProcessSkuUpdatesUseCase;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Infrastructure\Jobs\Inventory\UpdateSkuJob;
use App\Infrastructure\Linnworks\Dispatchers\QueuedInventoryDispatcher;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(QueuedInventoryDispatcher::class)]
#[CoversClass(ProcessSkuUpdatesUseCase::class)]
final class QueuedInventoryDispatcherTest extends TestCase
{
    #[Test]
    public function every_sku_update_in_one_run_is_enqueued(): void
    {
        Queue::fake();

        $enqueued = $this->app->make(ProcessSkuUpdatesUseCase::class)->execute([
            UpdateSkuCommand::provided('A', Sku::fromString('B'), SkuUpdateReason::Other),
            UpdateSkuCommand::provided('C', Sku::fromString('D'), SkuUpdateReason::Other),
            UpdateSkuCommand::generated('E', SkuUpdateReason::Other),
        ]);

        self::assertSame(3, $enqueued);
        Queue::assertPushed(UpdateSkuJob::class, 3);
    }
}
