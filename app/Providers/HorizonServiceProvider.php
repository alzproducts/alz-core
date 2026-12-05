<?php

declare(strict_types=1);

namespace App\Providers;

use App\Presentation\Http\Middleware\HorizonBasicAuthMiddleware;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use Override;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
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
