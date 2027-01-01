<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\OrderRefund\FailedRefundRepositoryInterface;
use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\Contracts\OrderRefund\RefundReceiptClientInterface;
use App\Application\Contracts\OrderRefund\ShopwiredRefundClientInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\Contracts\OrderRefund\UnfinishedRefundQueryRepositoryInterface;
use App\Infrastructure\Linnworks\LinnworksClientFactory;
use App\Infrastructure\OrderRefund\Dispatchers\QueuedOrderRefundDispatcher;
use App\Infrastructure\OrderRefund\Repositories\EloquentFailedRefundRepository;
use App\Infrastructure\OrderRefund\Repositories\EloquentStaffRefundRepository;
use App\Infrastructure\OrderRefund\Repositories\RefundOrderQueryRepository;
use App\Infrastructure\OrderRefund\Repositories\UnfinishedRefundQueryRepository;
use App\Infrastructure\QuickBooks\QuickBooksRefundReceiptClient;
use App\Infrastructure\Shopwired\ShopwiredClientFactory;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class OrderRefundServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->bind(StaffRefundRepositoryInterface::class, EloquentStaffRefundRepository::class);
        $this->app->bind(FailedRefundRepositoryInterface::class, EloquentFailedRefundRepository::class);
        $this->app->bind(UnfinishedRefundQueryRepositoryInterface::class, UnfinishedRefundQueryRepository::class);
        $this->app->bind(RefundOrderQueryRepositoryInterface::class, RefundOrderQueryRepository::class);
        $this->app->bind(OrderRefundDispatcherInterface::class, QueuedOrderRefundDispatcher::class);
        $this->app->bind(RefundReceiptClientInterface::class, QuickBooksRefundReceiptClient::class);
        $this->app->bind(
            ShopwiredRefundClientInterface::class,
            static fn(Application $app): ShopwiredRefundClientInterface => $app->make(ShopwiredClientFactory::class)->createRefundClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->bind(
            LinnworksRefundClientInterface::class,
            static fn(Application $app): LinnworksRefundClientInterface => $app->make(LinnworksClientFactory::class)->createRefundClient($app->make(TransientLogThrottle::class)),
        );
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            StaffRefundRepositoryInterface::class,
            FailedRefundRepositoryInterface::class,
            UnfinishedRefundQueryRepositoryInterface::class,
            RefundOrderQueryRepositoryInterface::class,
            OrderRefundDispatcherInterface::class,
            RefundReceiptClientInterface::class,
            ShopwiredRefundClientInterface::class,
            LinnworksRefundClientInterface::class,
        ];
    }
}
