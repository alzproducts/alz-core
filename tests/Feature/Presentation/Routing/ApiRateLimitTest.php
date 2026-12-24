<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Routing;

use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use App\Presentation\Http\Middleware\AuthenticateServiceCallerMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use App\Presentation\Http\Middleware\ThrottleServiceCallerMiddleware;
use App\Presentation\Http\Middleware\ThrottleSignedInUserMiddleware;
use App\Providers\RateLimitServiceProvider;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversNothing]
final class ApiRateLimitTest extends TestCase
{
    private const string USER_A = '0b5f6a52-8d5e-4c1e-9f0a-1a2b3c4d5e6f';

    private const string USER_B = '7c8d9e0f-1a2b-4c3d-8e4f-5a6b7c8d9e0f';

    private const string SHARED_IP = '203.0.113.10';

    private const array ROUTES_PACED_BY_THE_SHOPWIRED_LIMITER_INSTEAD = ['api/shopwired/{path}'];

    /** @var object{calls: int} */
    private object $jwt;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->jwt = new class {
            public int $calls = 0;

            public function handle(Request $request, Closure $next): Response
            {
                ++$this->calls;
                $userId = $request->headers->get('X-Test-User');

                if ($userId === null) {
                    return new JsonResponse(['message' => 'Unauthenticated'], 401);
                }

                $request->attributes->set(
                    AuthenticatedUser::REQUEST_ATTRIBUTE,
                    new AuthenticatedUser(id: $userId, email: 'staff@example.com', isApproved: true, roleName: 'admin'),
                );

                return $next($request);
            }
        };

        $jwt = $this->jwt;
        $this->app->bind(ValidateSupabaseJwtMiddleware::class, static fn(): object => $jwt);
        $this->app->bind(EnsureUserApprovedMiddleware::class, static fn(): object => new class {
            public function handle(Request $request, Closure $next): Response
            {
                return $next($request);
            }
        });
    }

    #[Test]
    public function unauthenticated_flood_is_throttled_by_ip_before_the_jwt_is_verified(): void
    {
        for ($i = 0; $i < RateLimitServiceProvider::GLOBAL_PER_MINUTE; $i++) {
            $this->callUserRoute(null)->assertUnauthorized();
        }

        $this->callUserRoute(null)->assertTooManyRequests();
        self::assertSame(RateLimitServiceProvider::GLOBAL_PER_MINUTE, $this->jwt->calls);
    }

    #[Test]
    public function each_user_on_a_shared_ip_has_their_own_api_bucket(): void
    {
        for ($i = 0; $i < RateLimitServiceProvider::API_PER_MINUTE; $i++) {
            $this->callUserRoute(self::USER_A)->assertOk();
        }

        $this->callUserRoute(self::USER_A)->assertTooManyRequests();
        $this->callUserRoute(self::USER_B)->assertOk();
    }

    #[Test]
    public function rejected_jwt_requests_do_not_spend_a_user_api_bucket(): void
    {
        for ($i = 0; $i < RateLimitServiceProvider::API_PER_MINUTE; $i++) {
            $this->callUserRoute(null)->assertUnauthorized();
        }

        for ($i = 0; $i < RateLimitServiceProvider::API_PER_MINUTE; $i++) {
            $this->callUserRoute(self::USER_A)->assertOk();
        }
    }

    #[Test]
    public function api_limiter_keys_on_the_authenticated_user_and_falls_back_to_ip(): void
    {
        $limiter = RateLimiter::limiter(ThrottleSignedInUserMiddleware::LIMITER);
        self::assertNotNull($limiter);

        $anonymous = Request::create('/api/user', server: ['REMOTE_ADDR' => self::SHARED_IP]);
        $signedIn = Request::create('/api/user', server: ['REMOTE_ADDR' => self::SHARED_IP]);
        $signedIn->attributes->set(
            AuthenticatedUser::REQUEST_ATTRIBUTE,
            new AuthenticatedUser(id: self::USER_A, email: 'staff@example.com', isApproved: true),
        );

        self::assertSame('ip:' . self::SHARED_IP, $limiter($anonymous)->key);
        self::assertSame('user:' . self::USER_A, $limiter($signedIn)->key);
    }

    #[Test]
    public function every_user_route_throttles_by_ip_before_the_jwt_and_by_user_after_it(): void
    {
        $router = $this->app->make(Router::class);
        $checked = 0;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $middleware = self::middleware($router, $route);
            $jwt = \array_search(ValidateSupabaseJwtMiddleware::class, $middleware, true);
            if ($jwt === false) {
                continue;
            }

            $global = \array_search(ThrottleRequests::class . ':global', $middleware, true);
            $api = \array_search(ThrottleSignedInUserMiddleware::class, $middleware, true);
            self::assertIsInt($global, "{$route->uri()} has no pre-auth throttle");
            self::assertIsInt($api, "{$route->uri()} has no per-user throttle");
            self::assertLessThan($jwt, $global, "{$route->uri()} throttles by IP after the JWT");
            self::assertGreaterThan($jwt, $api, "{$route->uri()} throttles per user before the JWT");

            $approval = \array_search(EnsureUserApprovedMiddleware::class, $middleware, true);
            if (\is_int($approval)) {
                self::assertGreaterThan($approval, $api, "{$route->uri()} throttles per user before approval");
            }

            $checked++;
        }

        self::assertGreaterThan(0, $checked);
    }

    #[Test]
    public function a_tokenless_flood_of_the_agent_route_is_throttled_by_ip(): void
    {
        for ($i = 0; $i < RateLimitServiceProvider::GLOBAL_PER_MINUTE; $i++) {
            $this->callAgentRoute()->assertUnauthorized();
        }

        $this->callAgentRoute()->assertTooManyRequests();
    }

    #[Test]
    public function every_service_caller_route_throttles_by_ip_before_the_token_check_and_by_caller_after_it(): void
    {
        $router = $this->app->make(Router::class);
        $checked = 0;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $middleware = self::middleware($router, $route);
            $auth = \array_find_key(
                $middleware,
                static fn(string $entry): bool => \str_starts_with($entry, AuthenticateServiceCallerMiddleware::class . ':'),
            );
            if ($auth === null) {
                continue;
            }

            $global = \array_search(ThrottleRequests::class . ':global', $middleware, true);
            $caller = \array_search(ThrottleServiceCallerMiddleware::class, $middleware, true);
            self::assertIsInt($global, "{$route->uri()} has no pre-auth throttle");
            self::assertLessThan($auth, $global, "{$route->uri()} throttles by IP after the token check");

            if (\in_array($route->uri(), self::ROUTES_PACED_BY_THE_SHOPWIRED_LIMITER_INSTEAD, true)) {
                self::assertFalse($caller, "{$route->uri()} has a per-caller throttle below the ShopWired limiter");

                continue;
            }

            self::assertIsInt($caller, "{$route->uri()} has no per-caller throttle");
            self::assertGreaterThan($auth, $caller, "{$route->uri()} throttles per caller before the token check");

            $checked++;
        }

        self::assertGreaterThan(0, $checked);
    }

    /**
     * @return list<string>
     */
    private static function middleware(Router $router, Route $route): array
    {
        return \array_values(\array_map(
            static fn(mixed $entry): string => \is_string($entry) ? $entry : '',
            $router->gatherRouteMiddleware($route),
        ));
    }

    private function callAgentRoute(): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => self::SHARED_IP])->getJson('/api/agent/reports/product-profit');
    }

    private function callUserRoute(?string $userId): TestResponse
    {
        $headers = $userId === null ? [] : ['X-Test-User' => $userId];

        return $this->withServerVariables(['REMOTE_ADDR' => self::SHARED_IP])->getJson('/api/user', $headers);
    }
}
