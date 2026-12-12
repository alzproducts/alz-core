<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api;

use App\Presentation\Http\Middleware\AuthenticateServiceCallerMiddleware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(AuthenticateServiceCallerMiddleware::class)]
final class AgentProductProfitReportEndpointTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SeedsRelatedLinnworksOrders;
    use SendsRoleTokens;

    private const string PATH = '/api/agent/reports/product-profit';

    private const string ADMIN_PATH = '/api/reports/product-profit';

    private const string QUERY = '?from=2026-11-01&to=2026-11-01&skus[]=APR-A&skus[]=APR-B';

    private const string BEARER = 'fake-agent-reports-bearer';

    private const string ALZ_CONNECT_BEARER = 'fake-alz-connect-bearer';

    private const string ALZ_CONNECT_IP = '203.0.113.10';

    private const string UNAUTHORIZED_BODY = '{"error":{"type":"unauthorized","message":"Unauthorized."}}';

    private int $nextShopwiredExternalId = 2_144_000_000;

    private int $nextNumOrderId = 980_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
        \config([
            'service-callers.agent_reports.token_sha256' => \hash('sha256', self::BEARER),
            'service-callers.alz_connect' => [
                'token_sha256' => \hash('sha256', self::ALZ_CONNECT_BEARER),
                'allowed_ips' => self::ALZ_CONNECT_IP,
            ],
        ]);
    }

    #[Test]
    public function the_agent_token_gets_the_body_the_admin_route_returns_for_the_same_query(): void
    {
        $this->order([['sku' => 'APR-A', 'total' => '30.000000'], ['sku' => 'APR-B', 'total' => '12.500000']]);
        $this->supplierCost('APR-A', '11.0000');

        $agent = $this->request('GET', self::PATH . self::QUERY, 'Bearer ' . self::BEARER)->assertOk();
        $admin = $this->asRole('admin')->getJson(self::ADMIN_PATH . self::QUERY)->assertOk();

        self::assertSame(['APR-A', 'APR-B'], \array_column($agent->json('data'), 'sku'));
        self::assertSame('42.50', $agent->json('row_totals.net_sales'));
        self::assertSame($admin->getContent(), $agent->getContent());
    }

    #[Test]
    public function the_agent_token_is_accepted_from_any_client_ip(): void
    {
        foreach (['198.51.100.20', '2001:db8::1', self::ALZ_CONNECT_IP] as $clientIp) {
            $this->request('GET', self::PATH . self::QUERY, 'Bearer ' . self::BEARER, $clientIp)->assertOk();
        }
    }

    #[Test]
    public function a_request_with_no_token_is_refused_and_logged_to_the_security_log(): void
    {
        $securityLogger = Mockery::spy();
        Log::clearResolvedInstances();
        Log::spy();
        Log::shouldReceive('channel')->andReturnUsing(
            static fn(?string $channel = null): MockInterface => $channel === 'security' ? $securityLogger : Mockery::spy(),
        );

        $response = $this->request('GET', self::PATH . self::QUERY, null);

        $response->assertUnauthorized();
        self::assertSame(self::UNAUTHORIZED_BODY, $response->getContent());
        $securityLogger->shouldHaveReceived('warning')->once()->with(
            'Service caller refused',
            Mockery::on(static fn(array $context): bool => $context['event'] === 'api.service_caller.invalid_token'
                && $context['caller'] === 'agent_reports'),
        );
    }

    #[Test]
    public function a_wrong_token_is_refused(): void
    {
        $response = $this->request('GET', self::PATH . self::QUERY, 'Bearer wrong');

        $response->assertUnauthorized();
        self::assertSame(self::UNAUTHORIZED_BODY, $response->getContent());
    }

    #[Test]
    #[DataProvider('blankHashes')]
    public function every_token_is_refused_while_the_configured_hash_is_blank(?string $hash): void
    {
        \config(['service-callers.agent_reports.token_sha256' => $hash]);

        $this->request('GET', self::PATH . self::QUERY, 'Bearer ' . self::BEARER)->assertUnauthorized();
        $this->request('GET', self::PATH . self::QUERY, 'Bearer ')->assertUnauthorized();
        $this->request('GET', self::PATH . self::QUERY, null)->assertUnauthorized();
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function blankHashes(): array
    {
        return [
            'unset' => [null],
            'empty' => [''],
            'spaces' => ['  '],
        ];
    }

    #[Test]
    #[DataProvider('writeMethods')]
    public function a_write_method_on_the_agent_path_is_not_allowed(string $method): void
    {
        $this->request($method, self::PATH, 'Bearer ' . self::BEARER)->assertMethodNotAllowed();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeMethods(): array
    {
        return [
            'POST' => ['POST'],
            'PUT' => ['PUT'],
            'PATCH' => ['PATCH'],
            'DELETE' => ['DELETE'],
        ];
    }

    #[Test]
    public function the_agent_token_cannot_write_cost_prices(): void
    {
        $this->request('PUT', '/api/products/cost-prices', 'Bearer ' . self::BEARER)->assertUnauthorized();
    }

    #[Test]
    public function the_agent_token_cannot_read_the_jwt_report_route(): void
    {
        $this->request('GET', self::ADMIN_PATH . self::QUERY, 'Bearer ' . self::BEARER)->assertUnauthorized();
    }

    #[Test]
    public function the_alz_connect_token_cannot_read_the_agent_route(): void
    {
        $this->request('GET', self::PATH . self::QUERY, 'Bearer ' . self::ALZ_CONNECT_BEARER, self::ALZ_CONNECT_IP)
            ->assertUnauthorized();
    }

    #[Test]
    public function the_agent_token_cannot_read_the_alz_connect_route(): void
    {
        $this->request('GET', '/api/orders/status-summary', 'Bearer ' . self::BEARER, self::ALZ_CONNECT_IP)
            ->assertUnauthorized();
    }

    private function request(
        string $method,
        string $uri,
        ?string $authorization,
        string $clientIp = '198.51.100.20',
    ): TestResponse {
        $server = ['REMOTE_ADDR' => $clientIp, 'HTTP_ACCEPT' => 'application/json'];

        if ($authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $authorization;
        }

        return $this->call($method, $uri, [], [], [], $server);
    }
}
