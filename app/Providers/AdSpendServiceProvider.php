<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Contracts\AdSpend\AdProductSpendSyncDispatcherInterface;
use App\Infrastructure\AdSpend\Dispatchers\QueuedAdProductSpendSyncDispatcher;
use App\Infrastructure\AdSpend\Repositories\EloquentAdProductDailySpendRepository;
use App\Infrastructure\BingAds\BingAdsProductSpendClient;
use App\Infrastructure\GoogleAds\GoogleAdsProductSpendClient;
use App\Infrastructure\Integrations\IntegrationCredentials;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class AdSpendServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->singleton(AdProductDailySpendRepositoryInterface::class, EloquentAdProductDailySpendRepository::class);
        $this->app->singleton(AdProductSpendSyncDispatcherInterface::class, QueuedAdProductSpendSyncDispatcher::class);

        $this->app->singleton(
            ProductSpendClientResolverService::class,
            static fn(Container $app): ProductSpendClientResolverService => new ProductSpendClientResolverService([
                ...IntegrationCredentials::areSet(IntegrationCredentials::GOOGLE_ADS) ? [$app->make(GoogleAdsProductSpendClient::class)] : [],
                ...IntegrationCredentials::areSet(IntegrationCredentials::BING_ADS) ? [$app->make(BingAdsProductSpendClient::class)] : [],
            ]),
        );
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            AdProductDailySpendRepositoryInterface::class,
            AdProductSpendSyncDispatcherInterface::class,
            ProductSpendClientResolverService::class,
        ];
    }
}
