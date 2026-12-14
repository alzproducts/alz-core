<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\Contracts\Inventory\InventoryDispatcherInterface;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Infrastructure\Jobs\Inventory\UpdateSkuJob;
use App\Infrastructure\Linnworks\Dispatchers\QueuedInventoryDispatcher;
use App\Presentation\Console\Commands\UpdateSkusCommand;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateSkusCommand::class)]
final class UpdateSkusCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(InventoryDispatcherInterface::class, Mockery::mock(InventoryDispatcherInterface::class));
    }

    #[Test]
    public function every_invalid_mapping_is_listed_and_nothing_is_dispatched(): void
    {
        $this->artisan('inventory:update-skus', ['mappings' => ['NO-SEPARATOR', ':NEW-SKU', 'OLD-SKU: ', 'GOOD-OLD:GOOD-NEW']])
            ->expectsOutputToContain("'NO-SEPARATOR' - must be in old_sku:new_sku or old_sku:generate format")
            ->expectsOutputToContain("':NEW-SKU' - old SKU cannot be empty")
            ->expectsOutputToContain("'OLD-SKU: ' - invalid new SKU")
            ->assertFailed();
    }

    #[Test]
    public function valid_mappings_are_previewed_on_a_dry_run(): void
    {
        $this->artisan('inventory:update-skus', ['mappings' => ['OLD-ONE:NEW-ONE', 'OLD-TWO:generate'], '--dry-run' => true])
            ->expectsTable(['Old SKU', 'New SKU', 'Type'], [
                ['OLD-ONE', 'NEW-ONE', 'provided'],
                ['OLD-TWO', '(auto-generate)', 'generated'],
            ])
            ->assertSuccessful();
    }

    #[Test]
    public function every_mapping_is_enqueued_and_the_printed_count_matches(): void
    {
        Queue::fake();
        $this->app->instance(InventoryDispatcherInterface::class, new QueuedInventoryDispatcher());

        $this->artisan('inventory:update-skus', ['mappings' => ['A:B', 'C:D', 'E:F']])
            ->expectsOutputToContain('3 job(s) enqueued.')
            ->assertSuccessful();

        $processed = [];
        foreach (Queue::pushed(UpdateSkuJob::class) as $job) {
            new Pipeline($this->app)
                ->send($job->withFakeQueueInteractions())
                ->through($job->middleware())
                ->then(static function (UpdateSkuJob $job) use (&$processed): void {
                    $processed[] = $job->command->oldSku . ':' . $job->command->newSku?->value;
                });
            $job->assertNotReleased();
        }
        self::assertSame(['A:B', 'C:D', 'E:F'], $processed);
    }

    #[Test]
    public function a_sku_named_in_two_mappings_is_refused_before_anything_is_enqueued(): void
    {
        Queue::fake();
        $this->app->instance(InventoryDispatcherInterface::class, new QueuedInventoryDispatcher());

        $this->artisan('inventory:update-skus', ['mappings' => ['A:B', 'b:C', 'D:E']])
            ->expectsOutputToContain("'B' - appears in 2 mappings")
            ->assertFailed();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function a_case_only_rename_is_not_refused_as_a_repeated_sku(): void
    {
        Queue::fake();
        $this->app->instance(InventoryDispatcherInterface::class, new QueuedInventoryDispatcher());

        $this->artisan('inventory:update-skus', ['mappings' => ['abc-1:ABC-1']])
            ->expectsOutputToContain('1 job(s) enqueued.')
            ->assertSuccessful();
    }

    #[Test]
    public function the_printed_count_is_the_number_actually_enqueued(): void
    {
        $this->app->instance(InventoryDispatcherInterface::class, new class implements InventoryDispatcherInterface {
            private int $calls = 0;

            #[Override]
            public function dispatchSkuUpdate(UpdateSkuCommand $command): bool
            {
                return ++$this->calls !== 2;
            }
        });

        $this->artisan('inventory:update-skus', ['mappings' => ['A:B', 'C:D', 'E:F']])
            ->expectsOutputToContain('2 job(s) enqueued.')
            ->doesntExpectOutputToContain('3 job(s) enqueued.')
            ->expectsOutputToContain('1 mapping(s) were not enqueued')
            ->assertFailed();
    }
}
