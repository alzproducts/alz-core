<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSettingsInterface;
use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOAuthClientInterface;
use App\Application\Contracts\QuickBooks\QuickBooksRealmInterface;
use Illuminate\Contracts\Queue\Factory;

/**
 * What every worker shares and no history changes.
 */
final readonly class SyncRunStubs
{
    public function __construct(
        public OrderSyncSettingsInterface $settings,
        public QuickBooksRealmInterface $realm,
        public QuickBooksMappingRepositoryInterface $mappings,
        public QuickBooksOAuthClientInterface $oauth,
        public LockManagerInterface $locks,
        public Factory $queues,
    ) {}
}
