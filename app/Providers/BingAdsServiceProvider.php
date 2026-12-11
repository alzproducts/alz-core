<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\AdSpend\UseCases\SyncAdSpendUseCase;
use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\BingAdsClientInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Infrastructure\BingAds\BingAdsClientFactory;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsConversionAdapter;
use App\Infrastructure\BingAds\BingAdsConversionClient;
use App\Infrastructure\BingAds\BingAdsConversionService;
use App\Infrastructure\BingAds\BingAdsProductSpendClient;
use App\Infrastructure\BingAds\BingAdsSessionManager;
use App\Infrastructure\BingAds\EloquentBingAdsConnectionRepository;
use App\Infrastructure\Jobs\Mixpanel\SyncBingAdsToMixpanelJob;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Phone\PhoneNormalisationService;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class BingAdsServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerConnectionRepository();
        $this->registerSessionManager();
        $this->registerClient();
        $this->registerProductSpendClient();
        $this->registerConversionClient();
        $this->registerContextualBindings();
    }

    private function registerConnectionRepository(): void
    {
        // intentional: built from createConfig(), not the conversion config singleton, so spend sync never needs the conversion goal name.
        $this->app->bind(
            BingAdsConnectionRepositoryInterface::class,
            static fn(Container $app): BingAdsConnectionRepositoryInterface => new EloquentBingAdsConnectionRepository(
                $app->make(EloquentGateway::class),
                $app->make(ApiKeyCipherInterface::class),
                BingAdsClientFactory::createConfig(),
            ),
        );
    }

    private function registerSessionManager(): void
    {
        $this->app->singleton(
            BingAdsSessionManager::class,
            static fn(Container $app): BingAdsSessionManager => new BingAdsSessionManager(
                BingAdsClientFactory::createConfig(),
                $app->make(LockableCacheInterface::class),
                $app->make(BingAdsConnectionRepositoryInterface::class),
            ),
        );
    }

    private function registerClient(): void
    {
        $this->app->singleton(
            BingAdsClientInterface::class,
            static fn(Container $app): BingAdsClientInterface => BingAdsClientFactory::create(
                $app->make(BingAdsSessionManager::class),
                $app->make(TransientLogThrottle::class),
            ),
        );
    }

    private function registerProductSpendClient(): void
    {
        $this->app->singleton(
            BingAdsProductSpendClient::class,
            static fn(Container $app): BingAdsProductSpendClient => BingAdsClientFactory::createProductSpendClient(
                $app->make(BingAdsSessionManager::class),
                $app->make(TransientLogThrottle::class),
                $app->make(RedisFactory::class),
            ),
        );
    }

    private function registerConversionClient(): void
    {
        $this->registerConversionConfig();
        $this->registerConversionClientBinding();
        $this->registerConversionServiceBinding();
    }

    private function registerConversionConfig(): void
    {
        $this->app->singleton(
            BingAdsConfig::class,
            static fn(): BingAdsConfig => BingAdsClientFactory::createConversionConfig(),
        );
    }

    private function registerConversionClientBinding(): void
    {
        $this->app->singleton(
            BingAdsConversionClient::class,
            static fn(Container $app): BingAdsConversionClient => BingAdsClientFactory::createConversionClient(
                $app->make(BingAdsSessionManager::class),
                $app->make(BingAdsConfig::class),
                $app->make(TransientLogThrottle::class),
            ),
        );
    }

    private function registerConversionServiceBinding(): void
    {
        $this->app->singleton(
            BingAdsConversionService::class,
            static fn(Container $app): BingAdsConversionService => new BingAdsConversionService(
                $app->make(BingAdsConversionClient::class),
                $app->make(BingAdsConfig::class),
                $app->make(PhoneNormalisationService::class),
            ),
        );

        $this->app->singleton(
            BingAdsConversionAdapter::class,
            static fn(Container $app): BingAdsConversionAdapter => new BingAdsConversionAdapter(
                $app->make(BingAdsConversionService::class),
            ),
        );
    }

    private function registerContextualBindings(): void
    {
        $this->app->when(SyncBingAdsToMixpanelJob::class)
            ->needs(SyncAdSpendUseCase::class)
            ->give(
                /**
                 * @throws BindingResolutionException
                 */
                static fn(Container $app): SyncAdSpendUseCase => new SyncAdSpendUseCase(
                    $app->make(BingAdsClientInterface::class),
                    $app->make(MixpanelClientInterface::class),
                    $app->make(LoggerInterface::class),
                ),
            );
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            BingAdsClientInterface::class,
            BingAdsProductSpendClient::class,
            BingAdsConversionClient::class,
            BingAdsConversionService::class,
            BingAdsConversionAdapter::class,
            BingAdsSessionManager::class,
            BingAdsConnectionRepositoryInterface::class,
        ];
    }
}
