<?php

declare(strict_types=1);

namespace App\Providers;

use App\Presentation\Http\Middleware\HorizonBasicAuthMiddleware;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use Laravel\Horizon\SupervisorCommandString;
use Laravel\Horizon\WorkerCommandString;
use Override;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    // intentional: each is its own process and cannot share OPcache, so it only slows starts and adds memory
    private const string WORKER_COMMAND = 'exec @php -d opcache.enable_cli=0 artisan horizon:work';

    private const string SUPERVISOR_COMMAND = 'exec @php -d opcache.enable_cli=0 artisan horizon:supervisor';

    #[Override]
    public function register(): void
    {
        parent::register();

        WorkerCommandString::$command = self::WORKER_COMMAND;
        SupervisorCommandString::$command = self::SUPERVISOR_COMMAND;
    }

    #[Override]
    protected function gate(): void
    {
        Gate::define('viewHorizon', static fn(mixed $user = null): bool => self::basicAuthGuardsDashboard());
    }

    private static function basicAuthGuardsDashboard(): bool
    {
        return \in_array(HorizonBasicAuthMiddleware::class, Config::array('horizon.middleware', []), true);
    }
}
