<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\AdSpend\UseCases\SyncAdSpendUseCase;
use App\Application\Contracts\BingAdsClientInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Infrastructure\BingAds\BingAdsClientFactory;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsConversionAdapter;
use App\Infrastructure\BingAds\BingAdsConversionClient;
use App\Infrastructure\BingAds\BingAdsConversionService;
use App\Infrastructure\BingAds\BingAdsSessionManager;
use App\Infrastructure\Jobs\Mixpanel\SyncBingAdsToMixpanelJob;
use App\Infrastructure\Phone\PhoneNormalisationService;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class BingAdsServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerSessionManager();
        $this->registerClient();
        $this->registerConversionClient();
        $this->registerContextualBindings();
    }

    private function registerSessionManager(): void
    {
        $this->app->singleton(
            BingAdsSessionManager::class,
            static fn(Container $app): BingAdsSessionManager => new BingAdsSessionManager(
                self::createConfig(),
                $app->make(LockableCacheInterface::class),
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
            BingAdsConversionClient::class,
            BingAdsConversionService::class,
            BingAdsConversionAdapter::class,
            BingAdsSessionManager::class,
        ];
    }

    private static function createConfig(): BingAdsConfig
    {
        return new BingAdsConfig(
            clientId: Config::string('bing-ads.client_id', ''),
            clientSecret: Config::string('bing-ads.client_secret', ''),
            refreshToken: Config::string('bing-ads.refresh_token', ''),
            developerToken: Config::string('bing-ads.developer_token', ''),
            accountId: Config::string('bing-ads.account_id', ''),
            customerId: Config::string('bing-ads.customer_id', ''),
            environment: Config::string('bing-ads.environment', 'Production'),
            reportPollIntervalSeconds: Config::integer('bing-ads.report_poll_interval_seconds', 10),
            reportPollMaxAttempts: Config::integer('bing-ads.report_poll_max_attempts', 30),
        );
    }
}
