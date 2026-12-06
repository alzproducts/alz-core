<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use Illuminate\Console\Command;
use Throwable;

final class DispatchBaselineSyncsCommand extends Command
{
    protected $signature = 'app:dispatch-baseline-syncs';

    protected $description = 'Dispatch baseline definition sync jobs (custom fields + filter groups)';

    public function handle(ShopwiredSyncDispatcherInterface $dispatcher): int
    {
        try {
            $this->info('Dispatching baseline sync jobs...');

            $dispatcher->dispatchCustomFieldsSync();
            $this->line('  Custom field definitions sync dispatched');

            $dispatcher->dispatchFilterGroupsSync();
            $this->line('  Filter groups sync dispatched');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Failed to dispatch baseline sync jobs: ' . $e->getMessage());
            $this->line('  Check: queue connection is configured and reachable');

            return self::FAILURE;
        }
    }
}
