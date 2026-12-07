<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use Illuminate\Console\Command;
use Throwable;

final class DispatchBaselineSyncsCommand extends Command
{
    protected $signature = 'app:dispatch-baseline-syncs
                            {--dry-run : List the sync jobs without dispatching them}';

    protected $description = 'Dispatch baseline definition sync jobs (custom fields + filter groups)';

    public function handle(ShopwiredSyncDispatcherInterface $dispatcher): int
    {
        if ($this->option('dry-run') === true) {
            $this->info('Dry run: would dispatch the custom field definitions sync and the filter groups sync');

            return self::SUCCESS;
        }

        return $this->dispatchSyncs($dispatcher);
    }

    private function dispatchSyncs(ShopwiredSyncDispatcherInterface $dispatcher): int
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
