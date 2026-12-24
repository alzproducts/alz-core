<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\Checkout\BasketRecoveryQueryInterface;
use App\Application\Contracts\Checkout\BasketSnapshotRepositoryInterface;
use App\Application\Contracts\Checkout\OrderCheckoutRecordQueryInterface;
use App\Infrastructure\Ingest\Checkout\Repositories\BasketRecoveryQueryRepository;
use App\Infrastructure\Ingest\Checkout\Repositories\EloquentBasketSnapshotRepository;
use App\Infrastructure\Ingest\Checkout\Repositories\OrderCheckoutRecordQueryRepository;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class CheckoutServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->singleton(
            BasketSnapshotRepositoryInterface::class,
            EloquentBasketSnapshotRepository::class,
        );

        $this->app->singleton(
            BasketRecoveryQueryInterface::class,
            BasketRecoveryQueryRepository::class,
        );

        $this->app->singleton(
            OrderCheckoutRecordQueryInterface::class,
            OrderCheckoutRecordQueryRepository::class,
        );
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            BasketRecoveryQueryInterface::class,
            BasketSnapshotRepositoryInterface::class,
            OrderCheckoutRecordQueryInterface::class,
        ];
    }
}
