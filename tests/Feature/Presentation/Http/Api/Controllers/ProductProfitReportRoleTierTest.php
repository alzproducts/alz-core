<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Presentation\Http\Middleware\EnsureRoleTierMiddleware;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route as RouteFacade;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(EnsureRoleTierMiddleware::class)]
final class ProductProfitReportRoleTierTest extends TestCase
{
    use DatabaseTransactions;
    use SendsRoleTokens;

    private const string URL = '/api/reports/product-profit';

    private const string RANGE = '?from=2026-11-01&to=2026-11-01';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    #[DataProvider('refusedRoles')]
    public function a_role_below_admin_is_forbidden(string $role): void
    {
        $this->asRole($role)->getJson(self::URL . self::RANGE)->assertForbidden();
    }

    #[Test]
    public function an_admin_reads_the_report(): void
    {
        $this->asRole('admin')->getJson(self::URL . self::RANGE)->assertOk();
    }

    #[Test]
    public function a_later_sub_route_in_the_report_group_is_forbidden_to_a_manager(): void
    {
        $this->addRouteToReportGroup('probe');

        $this->asRole('manager')->getJson(self::URL . '/probe')->assertForbidden();
        $this->asRole('admin')->getJson(self::URL . '/probe')->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedRoles(): array
    {
        return [
            'manager' => ['manager'],
            'standard' => ['standard'],
        ];
    }

    /**
     * Replays routes/api.php on a second router that appends a route inside the report's prefix group,
     * then serves that route from the application's router. It carries only what the groups give it.
     */
    private function addRouteToReportGroup(string $uri): void
    {
        $router = $this->app->make(Router::class);
        $replay = new class ($this->app->make(Dispatcher::class), $this->app, $uri) extends Router {
            public ?Route $probe = null;

            public function __construct(Dispatcher $events, Container $container, private readonly string $probeUri)
            {
                parent::__construct($events, $container);
            }

            #[Override]
            public function group(array $attributes, $routes): static
            {
                if (($attributes['prefix'] ?? null) !== 'reports/product-profit' || !$routes instanceof Closure) {
                    return parent::group($attributes, $routes);
                }

                return parent::group($attributes, function () use ($routes): void {
                    $routes($this);
                    $this->probe = $this->get($this->probeUri, static fn(): array => []);
                });
            }
        };

        RouteFacade::swap($replay);
        $replay->prefix('api')->middleware('api')->group(\base_path('routes/api.php'));
        RouteFacade::swap($router);

        self::assertNotNull($replay->probe, 'routes/api.php has no reports/product-profit prefix group.');
        $router->getRoutes()->add($replay->probe->setRouter($router));
    }
}
