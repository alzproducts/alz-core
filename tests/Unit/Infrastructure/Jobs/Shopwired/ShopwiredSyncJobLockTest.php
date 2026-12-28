<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Shopwired;

use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCustomersJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SyncShopwiredCustomersJob::class)]
final class ShopwiredSyncJobLockTest extends TestCase
{
    #[Test]
    public function a_quick_customer_sync_shares_the_full_sync_lock(): void
    {
        self::assertSame(new SyncShopwiredCustomersJob()->uniqueId(), new SyncShopwiredCustomersJob(5, 5)->uniqueId());
    }
}
