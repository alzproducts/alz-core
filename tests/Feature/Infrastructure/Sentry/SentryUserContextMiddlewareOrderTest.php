<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Sentry;

use App\Infrastructure\Sentry\SentryUserContextMiddleware;
use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class SentryUserContextMiddlewareOrderTest extends TestCase
{
    #[Test]
    public function every_route_sets_the_sentry_user_only_after_the_jwt_is_validated(): void
    {
        $router = $this->app->make(Router::class);
        $checked = 0;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $middleware = self::middlewareClasses($router, $route);
            $sentryPosition = \array_search(SentryUserContextMiddleware::class, $middleware, true);
            if ($sentryPosition === false) {
                continue;
            }

            $jwtPosition = \array_search(ValidateSupabaseJwtMiddleware::class, $middleware, true);
            self::assertIsInt($jwtPosition, "{$route->uri()} sets the Sentry user without validating a JWT");
            self::assertLessThan($sentryPosition, $jwtPosition, "{$route->uri()} sets the Sentry user before validating the JWT");
            $checked++;
        }

        self::assertGreaterThan(0, $checked);
    }

    /**
     * @return list<string>
     */
    private static function middlewareClasses(Router $router, Route $route): array
    {
        return \array_values(\array_map(
            static fn(mixed $middleware): string => \is_string($middleware) ? \explode(':', $middleware, 2)[0] : '',
            $router->gatherRouteMiddleware($route),
        ));
    }
}
