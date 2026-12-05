<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http;

use App\Presentation\Http\Api\Middleware\ForceJsonResponseMiddleware;
use App\Presentation\Http\Middleware\SetCloudflareClientIpMiddleware;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class GlobalMiddlewareStackTest extends TestCase
{
    private const string CLIENT_IP = '138.199.60.181';

    #[Test]
    public function the_cloudflare_client_ip_rewrite_runs_first_and_before_proxy_trust(): void
    {
        $global = $this->app->make(Kernel::class)->getGlobalMiddleware();

        self::assertSame([SetCloudflareClientIpMiddleware::class, ForceJsonResponseMiddleware::class], \array_slice($global, 0, 2));
        self::assertGreaterThan(0, \array_search(TrustProxies::class, $global, true));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function edgeProxyAddresses(): iterable
    {
        yield 'Cloudflare egress' => ['162.158.88.167'];
        yield 'Railway private network' => ['10.250.0.7'];
        yield 'another rotating egress' => ['172.70.42.9'];
    }

    #[Test]
    #[DataProvider('edgeProxyAddresses')]
    public function a_request_from_any_edge_proxy_address_resolves_to_the_cloudflare_client_ip(string $proxyIp): void
    {
        Route::get('/_test/global-client-ip', static fn(Request $request): string => (string) $request->ip());

        $this->call('GET', '/_test/global-client-ip', [], [], [], [
            'REMOTE_ADDR' => $proxyIp,
            'HTTP_CF_CONNECTING_IP' => self::CLIENT_IP,
        ])->assertOk()->assertContent(self::CLIENT_IP);
    }
}
