<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\Contracts\Inventory\InventoryDispatcherInterface;
use App\Presentation\Console\Commands\UpdateSkusCommand;
use Mockery;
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
}
