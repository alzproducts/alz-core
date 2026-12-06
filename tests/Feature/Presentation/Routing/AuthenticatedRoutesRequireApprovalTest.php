<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Routing;

use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class AuthenticatedRoutesRequireApprovalTest extends TestCase
{
    private const array PENDING_APPROVAL_ROUTES = [
        'GET api/user',
    ];

    #[Test]
    public function every_user_authenticated_route_requires_approval_unless_it_serves_pending_users(): void
    {
        $router = $this->app->make(Router::class);
        $unapproved = [];
        $authenticatedCount = 0;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $middleware = \array_values(\array_filter(
                $router->gatherRouteMiddleware($route),
                static fn(mixed $entry): bool => \is_string($entry),
            ));

            if (!\in_array(ValidateSupabaseJwtMiddleware::class, $middleware, true)) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                ++$authenticatedCount;

                if (!\in_array(EnsureUserApprovedMiddleware::class, $middleware, true)) {
                    $unapproved[] = "{$method} {$route->uri()}";
                }
            }
        }

        self::assertGreaterThan(\count(self::PENDING_APPROVAL_ROUTES), $authenticatedCount);
        self::assertSame(self::PENDING_APPROVAL_ROUTES, $unapproved);
    }
}
