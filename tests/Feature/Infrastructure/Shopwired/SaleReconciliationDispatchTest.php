<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\SaleStatePersistenceService;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\ReconcileProductSaleStateJob;
use App\Infrastructure\Shopwired\Dispatchers\QueuedSaleReconciliationDispatcher;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(QueuedSaleReconciliationDispatcher::class)]
#[CoversClass(ReconcileProductSaleStateJob::class)]
final class SaleReconciliationDispatchTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    #[Test]
    public function saved_settings_are_copied_at_once_while_a_delayed_check_waits(): void
    {
        // intentional: a unique job would drop the second check, and needs a cache shared by both dispatches to do so.
        Config::set('cache.default', 'array');
        Queue::fake();
        $this->app->instance(SaleSettingsRepositoryInterface::class, Mockery::mock(SaleSettingsRepositoryInterface::class));
        $productId = IntId::from(self::PRODUCT_ID);

        $this->app->make(SaleReconciliationDispatcherInterface::class)->dispatchReconciliation($productId);
        $this->app->make(SaleStatePersistenceService::class)->copySettingsToShopwired($productId, new SaleSettings(saleReason: 'Clearance'));

        $checks = Queue::pushed(ReconcileProductSaleStateJob::class);
        self::assertSame([self::PRODUCT_ID, self::PRODUCT_ID], $checks->map(static fn(ReconcileProductSaleStateJob $job): int => $job->productId->value)->all());
        self::assertSame([true, false], $checks->map(static fn(ReconcileProductSaleStateJob $job): bool => $job->delay !== null)->all());
    }
}
