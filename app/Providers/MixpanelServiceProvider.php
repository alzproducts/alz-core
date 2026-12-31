<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\ErrorReporterInterface;
use App\Application\Contracts\Mixpanel\MixpanelSyncDispatcherInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Mixpanel\UseCases\SyncLookupTableUseCase;
use App\Application\Mixpanel\UseCases\SyncOrdersToMixpanelUseCase;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Jobs\Mixpanel\SyncOrderLookupTableJob;
use App\Infrastructure\Jobs\Mixpanel\SyncProductLookupTableJob;
use App\Infrastructure\Mixpanel\Dispatchers\QueuedMixpanelSyncDispatcher;
use App\Infrastructure\Mixpanel\LookupTables\OrderLookupTableProvider;
use App\Infrastructure\Mixpanel\LookupTables\ProductLookupTableProvider;
use App\Infrastructure\Mixpanel\MixpanelClientFactory;
use App\Infrastructure\Mixpanel\MixpanelConfig;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class MixpanelServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerCoreServices();
        $this->registerOrderSync();
        $this->registerOrderLookupTableBinding();
        $this->registerProductLookupTableBinding();
    }

    private function registerCoreServices(): void
    {
        $this->app->singleton(MixpanelSyncDispatcherInterface::class, QueuedMixpanelSyncDispatcher::class);
        $this->app->singleton(MixpanelConfig::class, static fn(): MixpanelConfig => MixpanelClientFactory::createConfig());
        $this->app->singleton(MixpanelClientInterface::class, static fn(Container $app): MixpanelClientInterface => MixpanelClientFactory::create($app->make(TransientLogThrottle::class)));
    }

    private function registerOrderSync(): void
    {
        $this->app->singleton(SyncOrdersToMixpanelUseCase::class, function (): SyncOrdersToMixpanelUseCase {
            $analyticsSalt = self::resolveAnalyticsSalt();

            return new SyncOrdersToMixpanelUseCase(
                orderRepository: $this->app->make(OrderRepositoryInterface::class),
                customerRepository: $this->app->make(CustomerRepositoryInterface::class),
                mixpanel: $this->app->make(MixpanelClientInterface::class),
                errorReporter: $this->app->make(ErrorReporterInterface::class),
                analyticsSalt: $analyticsSalt,
                logger: $this->app->make(LoggerInterface::class),
            );
        });
    }

    private static function resolveAnalyticsSalt(): string
    {
        $analyticsSalt = \config('mixpanel.analytics_salt');

        if (! \is_string($analyticsSalt) || $analyticsSalt === '') {
            throw new InvalidConfigurationException(
                'mixpanel.analytics_salt',
                'ANALYTICS_SALT is blank; it must match the frontend for order_id_hashed deduplication.',
            );
        }

        return $analyticsSalt;
    }

    private function registerOrderLookupTableBinding(): void
    {
        $this->app->when(SyncOrderLookupTableJob::class)
            ->needs(SyncLookupTableUseCase::class)
            ->give(
                /**
                 * @throws BindingResolutionException
                 */
                static fn(Container $app): SyncLookupTableUseCase => new SyncLookupTableUseCase(
                    new OrderLookupTableProvider(
                        $app->make(MixpanelConfig::class),
                        $app->make(DatabaseGateway::class),
                    ),
                    $app->make(MixpanelClientInterface::class),
                    $app->make(LoggerInterface::class),
                ),
            );
    }

    private function registerProductLookupTableBinding(): void
    {
        $this->app->when(SyncProductLookupTableJob::class)
            ->needs(SyncLookupTableUseCase::class)
            ->give(
                /**
                 * @throws BindingResolutionException
                 */
                static fn(Container $app): SyncLookupTableUseCase => new SyncLookupTableUseCase(
                    new ProductLookupTableProvider(
                        $app->make(DatabaseGateway::class),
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
            MixpanelConfig::class,
            MixpanelClientInterface::class,
            MixpanelSyncDispatcherInterface::class,
            SyncOrdersToMixpanelUseCase::class,
        ];
    }
}
