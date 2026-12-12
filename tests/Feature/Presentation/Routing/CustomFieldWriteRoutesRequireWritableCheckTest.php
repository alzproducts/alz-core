<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Routing;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Presentation\Http\Middleware\EnsureCustomFieldsWritableMiddleware;
use App\Presentation\Http\Middleware\EnsureQueuedCustomFieldsWritableMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use App\Presentation\Http\Middleware\QueuedCustomFieldWriteEnum;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class CustomFieldWriteRoutesRequireWritableCheckTest extends TestCase
{
    private const array EXPECTED = [
        'PUT api/products/{productId}/custom-fields' => CustomFieldItemType::Product,
        'PUT api/categories/{categoryId}/custom-fields' => CustomFieldItemType::Category,
        'PUT api/brands/{brandId}/custom-fields' => CustomFieldItemType::Brand,
    ];

    #[Test]
    public function every_custom_field_write_route_carries_the_writable_check_for_its_item_type(): void
    {
        $writeRoutes = $this->customFieldWriteRoutes();

        self::assertSame(\array_keys(self::EXPECTED), \array_keys($writeRoutes));

        foreach ($writeRoutes as $key => $middleware) {
            self::assertContains(
                EnsureCustomFieldsWritableMiddleware::using(self::EXPECTED[$key]),
                $middleware,
                "Route [{$key}] lacks the admin-only write check for its item type.",
            );
        }
    }

    #[Test]
    public function the_writable_check_runs_after_the_approval_middleware(): void
    {
        foreach ($this->customFieldWriteRoutes() as $key => $middleware) {
            $approvalIndex = \array_search(EnsureUserApprovedMiddleware::class, $middleware, true);
            self::assertIsInt($approvalIndex, "Route [{$key}] lacks the approval middleware.");

            self::assertGreaterThan(
                $approvalIndex,
                \array_search(EnsureCustomFieldsWritableMiddleware::using(self::EXPECTED[$key]), $middleware, true),
                "Route [{$key}] runs the admin-only write check before the approval middleware.",
            );
        }
    }

    #[Test]
    public function queued_custom_field_write_routes_carry_their_check_after_the_approval_middleware(): void
    {
        $router = $this->app->make(Router::class);
        $expected = [
            'PUT api/products/{productId}/prices' => QueuedCustomFieldWriteEnum::SaleSettings,
            'POST api/products/free-delivery' => QueuedCustomFieldWriteEnum::FreeDelivery,
        ];

        foreach ($expected as $key => $write) {
            [$method, $uri] = \explode(' ', $key, 2);
            $route = $router->getRoutes()->match(Request::create('/' . \str_replace('{productId}', '1', $uri), $method));
            $middleware = \array_values(\array_filter(
                $router->gatherRouteMiddleware($route),
                static fn(mixed $entry): bool => \is_string($entry),
            ));

            $approvalIndex = \array_search(EnsureUserApprovedMiddleware::class, $middleware, true);
            $checkIndex = \array_search(EnsureQueuedCustomFieldsWritableMiddleware::using($write), $middleware, true);

            self::assertIsInt($approvalIndex, "Route [{$key}] lacks the approval middleware.");
            self::assertIsInt($checkIndex, "Route [{$key}] lacks the queued admin-only write check.");
            self::assertGreaterThan($approvalIndex, $checkIndex, "Route [{$key}] runs the check before the approval middleware.");
        }
    }

    #[Test]
    public function only_custom_field_write_routes_carry_the_writable_check(): void
    {
        $router = $this->app->make(Router::class);

        foreach ($router->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if ($route->getActionMethod() === 'updateCustomFields') {
                continue;
            }

            foreach ($router->gatherRouteMiddleware($route) as $entry) {
                self::assertFalse(
                    \is_string($entry) && \str_starts_with($entry, EnsureCustomFieldsWritableMiddleware::class),
                    "Route [{$route->uri()}] carries the admin-only write check but is not a custom-field write.",
                );
            }
        }
    }

    /**
     * Routes found by controller action, so a new custom-field write route without the check fails here.
     *
     * @return array<string, list<string>> route key ("METHOD uri") => resolved string middleware
     */
    private function customFieldWriteRoutes(): array
    {
        $router = $this->app->make(Router::class);
        $writeRoutes = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if ($route->getActionMethod() !== 'updateCustomFields') {
                continue;
            }

            $middleware = \array_values(\array_filter(
                $router->gatherRouteMiddleware($route),
                static fn(mixed $entry): bool => \is_string($entry),
            ));

            foreach ($route->methods() as $method) {
                $writeRoutes["{$method} {$route->uri()}"] = $middleware;
            }
        }

        return $writeRoutes;
    }
}
