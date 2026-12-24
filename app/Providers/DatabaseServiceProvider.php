<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\Customer\CustomerKeyBackfillRepositoryInterface;
use App\Application\Contracts\DatabaseConnectivityInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\EscalationsConfigRepositoryInterface;
use App\Application\Contracts\Operations\PricePeriodRepositoryInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Infrastructure\Customer\CustomerKeyHasher;
use App\Infrastructure\Customer\Repositories\EloquentCustomerKeyBackfillRepository;
use App\Infrastructure\Database\DatabaseConnectivityClient;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Operations\Repositories\EloquentPricePeriodRepository;
use App\Infrastructure\Operations\Repositories\EloquentSkuChangeRepository;
use App\Infrastructure\Persistence\Repositories\EscalationsConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class DatabaseServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerGateway();
        $this->registerCustomerKeyHasher();
        $this->registerRepositories();
    }

    private function registerGateway(): void
    {
        $this->app->singleton(
            DatabaseGatewayInterface::class,
            static fn(Application $app): DatabaseGatewayInterface => new DatabaseGateway(
                $app->make(LoggerInterface::class),
                $app->make(DatabaseManager::class),
            ),
        );

        $this->app->singleton(
            DatabaseGateway::class,
            static fn(Application $app): DatabaseGateway => $app->make(DatabaseGatewayInterface::class),
        );

        $this->app->bind(DatabaseConnectivityInterface::class, DatabaseConnectivityClient::class);
    }

    private function registerCustomerKeyHasher(): void
    {
        $this->app->singleton(CustomerKeyHasher::class, static function (Application $app): CustomerKeyHasher {
            $secret = \config('app.customer_key_secret');

            if (\is_string($secret) && $secret !== '') {
                return new CustomerKeyHasher($secret);
            }

            // intentional: logged, not thrown: a missing secret must never stop an order being saved.
            $app->make(LoggerInterface::class)->error('CUSTOMER_KEY_SECRET is not set, so orders are saved without a customer key');

            return new CustomerKeyHasher(null);
        });
    }

    private function registerRepositories(): void
    {
        $this->app->bind(CustomerKeyBackfillRepositoryInterface::class, EloquentCustomerKeyBackfillRepository::class);
        $this->app->bind(EscalationsConfigRepositoryInterface::class, EscalationsConfigRepository::class);
        $this->app->bind(PricePeriodRepositoryInterface::class, EloquentPricePeriodRepository::class);
        $this->app->bind(SkuChangeRepositoryInterface::class, EloquentSkuChangeRepository::class);
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            CustomerKeyBackfillRepositoryInterface::class,
            CustomerKeyHasher::class,
            DatabaseGatewayInterface::class,
            DatabaseGateway::class,
            DatabaseConnectivityInterface::class,
            EscalationsConfigRepositoryInterface::class,
            PricePeriodRepositoryInterface::class,
            SkuChangeRepositoryInterface::class,
        ];
    }
}
