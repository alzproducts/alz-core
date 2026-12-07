<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Presentation\Console\Commands\DispatchBaselineSyncsCommand;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(DispatchBaselineSyncsCommand::class)]
final class DispatchBaselineSyncsCommandTest extends TestCase
{
    #[Test]
    public function a_dry_run_dispatches_nothing(): void
    {
        $dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $dispatcher->shouldNotReceive('dispatchCustomFieldsSync');
        $dispatcher->shouldNotReceive('dispatchFilterGroupsSync');
        $this->app->instance(ShopwiredSyncDispatcherInterface::class, $dispatcher);

        $this->artisan('app:dispatch-baseline-syncs', ['--dry-run' => true])
            ->expectsOutput('Dry run: would dispatch the custom field definitions sync and the filter groups sync')
            ->assertSuccessful();
    }

    #[Test]
    public function a_run_dispatches_both_baseline_syncs(): void
    {
        $dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $dispatcher->shouldReceive('dispatchCustomFieldsSync')->once();
        $dispatcher->shouldReceive('dispatchFilterGroupsSync')->once();
        $this->app->instance(ShopwiredSyncDispatcherInterface::class, $dispatcher);

        $this->artisan('app:dispatch-baseline-syncs')->assertSuccessful();
    }
}
