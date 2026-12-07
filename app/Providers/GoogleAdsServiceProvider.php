<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\AdSpend\UseCases\SyncAdSpendUseCase;
use App\Application\Contracts\Conversion\GoogleAdsConversionProbeInterface;
use App\Application\Contracts\GoogleAdsClientInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Application\Mixpanel\UseCases\SyncLookupTableUseCase;
use App\Infrastructure\GoogleAds\GoogleAdsClientFactory;
use App\Infrastructure\GoogleAds\GoogleAdsConversionAdapter;
use App\Infrastructure\GoogleAds\GoogleAdsConversionClient;
use App\Infrastructure\GoogleAds\GoogleAdsConversionService;
use App\Infrastructure\GoogleAds\GoogleAdsProductSpendClient;
use App\Infrastructure\Jobs\Mixpanel\SyncCampaignLookupTableJob;
use App\Infrastructure\Jobs\Mixpanel\SyncGoogleAdsToMixpanelJob;
use App\Infrastructure\Mixpanel\LookupTables\CampaignLookupTableProvider;
use App\Infrastructure\Phone\PhoneNormalisationService;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class GoogleAdsServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerClient();
        $this->registerProductSpendClient();
        $this->registerConversionClient();
        $this->registerConversionProbe();
        $this->registerConversionAdapter();
        $this->registerAdSpendBinding();
        $this->registerLookupTableBinding();
    }

    private function registerClient(): void
    {
        $this->app->singleton(
            GoogleAdsClientInterface::class,
            static fn(Container $app): GoogleAdsClientInterface => GoogleAdsClientFactory::create($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerProductSpendClient(): void
    {
        $this->app->singleton(
            GoogleAdsProductSpendClient::class,
            static fn(Container $app): GoogleAdsProductSpendClient => GoogleAdsClientFactory::createProductSpendClient(
                $app->make(TransientLogThrottle::class),
                $app->make(RedisFactory::class),
            ),
        );
    }

    private function registerConversionClient(): void
    {
        $this->app->singleton(
            GoogleAdsConversionClient::class,
            static fn(Container $app): GoogleAdsConversionClient => GoogleAdsClientFactory::createConversionClient($app->make(TransientLogThrottle::class)),
        );

        $this->app->singleton(
            GoogleAdsConversionService::class,
            static fn(Container $app): GoogleAdsConversionService => new GoogleAdsConversionService(
                $app->make(GoogleAdsConversionClient::class),
                GoogleAdsClientFactory::createConversionConfig(),
                new PhoneNormalisationService(),
            ),
        );
    }

    private function registerConversionProbe(): void
    {
        $this->app->singleton(
            GoogleAdsConversionProbeInterface::class,
            static fn(Container $app): GoogleAdsConversionProbeInterface => GoogleAdsClientFactory::createConversionProbe($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerConversionAdapter(): void
    {
        $this->app->singleton(
            GoogleAdsConversionAdapter::class,
            static fn(Container $app): GoogleAdsConversionAdapter => new GoogleAdsConversionAdapter(
                $app->make(GoogleAdsConversionService::class),
            ),
        );
    }

    private function registerAdSpendBinding(): void
    {
        $this->app->when(SyncGoogleAdsToMixpanelJob::class)
            ->needs(SyncAdSpendUseCase::class)
            ->give(
                /**
                 * @throws BindingResolutionException
                 */
                static fn(Container $app): SyncAdSpendUseCase => new SyncAdSpendUseCase(
                    $app->make(GoogleAdsClientInterface::class),
                    $app->make(MixpanelClientInterface::class),
                    $app->make(LoggerInterface::class),
                ),
            );
    }

    private function registerLookupTableBinding(): void
    {
        $this->app->when(SyncCampaignLookupTableJob::class)
            ->needs(SyncLookupTableUseCase::class)
            ->give(
                /**
                 * @throws BindingResolutionException
                 */
                static fn(Container $app): SyncLookupTableUseCase => new SyncLookupTableUseCase(
                    new CampaignLookupTableProvider(
                        $app->make(GoogleAdsClientInterface::class),
                    ),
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
            GoogleAdsClientInterface::class,
            GoogleAdsProductSpendClient::class,
            GoogleAdsConversionClient::class,
            GoogleAdsConversionService::class,
            GoogleAdsConversionProbeInterface::class,
            GoogleAdsConversionAdapter::class,
        ];
    }
}
