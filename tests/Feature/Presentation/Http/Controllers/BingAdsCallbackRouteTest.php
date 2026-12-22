<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\BingAds\BingAdsStateStoreInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsSessionManager;
use App\Infrastructure\BingAds\CacheBingAdsStateStore;
use App\Presentation\Http\BingAds\Controllers\BingAdsCallbackController;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(BingAdsCallbackController::class)]
final class BingAdsCallbackRouteTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'public.bing_ads_connections';

    private const string ENVIRONMENT = 'Sandbox';

    private const string ENV_TOKEN = 'env-refresh-token';

    /** @var list<array<string, mixed>> */
    private array $codeExchanges = [];

    /** @var list<string> */
    private array $refreshedWith = [];

    private int $codeExchangeStatus = Response::HTTP_OK;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'bing-ads.client_id' => 'bing-client-id',
            'bing-ads.client_secret' => 'bing-client-secret',
            'bing-ads.refresh_token' => self::ENV_TOKEN,
            'bing-ads.developer_token' => 'developer-token',
            'bing-ads.account_id' => '123',
            'bing-ads.customer_id' => '456',
            'bing-ads.environment' => self::ENVIRONMENT,
        ]);
        Http::preventStrayRequests();
        $this->travelTo(new CarbonImmutable('2026-12-12T10:00:00+00:00'));
        DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->delete();
        $this->fakeMicrosoft();
    }

    #[Test]
    public function a_valid_callback_stores_the_consented_refresh_token(): void
    {
        $response = $this->hitCallback(['state' => $this->issueState(), 'code' => 'auth-code']);

        $response->assertOk();
        $response->assertSeeText('Bing Ads connected');
        $this->assertCount(1, $this->codeExchanges);
        $this->assertSame('authorization_code', $this->codeExchanges[0]['grant_type'] ?? null);
        $this->assertSame('auth-code', $this->codeExchanges[0]['code'] ?? null);
        $this->assertSame(\route('bingads.callback'), $this->codeExchanges[0]['redirect_uri'] ?? null);
        $row = DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->sole();
        $this->assertIsString($row->encrypted_refresh_token);
        $this->assertStringNotContainsString('consented-refresh', $row->encrypted_refresh_token);
        $this->assertSame('consented-refresh', $this->app->make(ApiKeyCipherInterface::class)->decrypt($row->encrypted_refresh_token)->value);
        $this->assertSame(\hash('sha256', self::ENV_TOKEN), $row->seed_token_sha256);
    }

    #[Test]
    public function the_first_refresh_after_a_callback_sends_the_stored_token_not_the_configured_one(): void
    {
        $this->storeConnection('older-rotated', 'an-older-env-token');

        $this->hitCallback(['state' => $this->issueState(), 'code' => 'auth-code'])->assertOk();
        $manager = $this->app->make(BingAdsSessionManager::class);
        $manager->invalidate();
        $manager->getSession();

        $this->assertSame(['consented-refresh'], $this->refreshedWith);
    }

    /**
     * @param array<string, mixed> $query
     */
    #[Test]
    #[DataProvider('rejectedCallbacks')]
    public function a_rejected_callback_answers_400_and_leaves_the_stored_connection(array $query): void
    {
        $before = $this->storeConnection('existing-refresh', self::ENV_TOKEN);
        $state = $this->issueState();
        $query = \array_map(static fn(mixed $v): mixed => $v === '{state}' ? $state : $v, $query);

        $response = $this->hitCallback($query);

        $response->assertStatus(Response::HTTP_BAD_REQUEST);
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertSame([], $this->codeExchanges);
        $this->assertSame($before, $this->storedRow());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function rejectedCallbacks(): array
    {
        return [
            'missing state' => [['code' => 'auth-code']],
            'unknown state' => [['state' => \str_repeat('a', 64), 'code' => 'auth-code']],
            'array state' => [['state' => ['x'], 'code' => 'auth-code']],
            'overlong state' => [['state' => \str_repeat('a', 4096), 'code' => 'auth-code']],
            'missing code' => [['state' => '{state}']],
            'consent denied' => [['state' => '{state}', 'error' => 'access_denied']],
        ];
    }

    #[Test]
    public function an_expired_state_answers_400_and_leaves_the_stored_connection(): void
    {
        $before = $this->storeConnection('existing-refresh', self::ENV_TOKEN);
        $state = $this->issueState();
        $this->travel(CacheBingAdsStateStore::TTL_SECONDS + 1)->seconds();

        $this->hitCallback(['state' => $state, 'code' => 'auth-code'])->assertStatus(Response::HTTP_BAD_REQUEST);

        $this->assertSame([], $this->codeExchanges);
        $this->assertSame($before, $this->storedRow());
    }

    #[Test]
    public function a_used_state_is_rejected_the_second_time(): void
    {
        $query = ['state' => $this->issueState(), 'code' => 'auth-code'];

        $this->hitCallback($query)->assertOk();
        $afterFirst = $this->storedRow();
        $this->hitCallback($query)->assertStatus(Response::HTTP_BAD_REQUEST);

        $this->assertCount(1, $this->codeExchanges);
        $this->assertSame($afterFirst, $this->storedRow());
    }

    #[Test]
    public function a_failed_code_exchange_answers_502_with_the_reconnect_hint(): void
    {
        $before = $this->storeConnection('existing-refresh', self::ENV_TOKEN);
        $this->codeExchangeStatus = Response::HTTP_BAD_REQUEST;

        $response = $this->hitCallback(['state' => $this->issueState(), 'code' => 'auth-code']);

        $response->assertStatus(Response::HTTP_BAD_GATEWAY);
        $response->assertSeeText('php artisan bingads:connect');
        $this->assertSame($before, $this->storedRow());
    }

    private function fakeMicrosoft(): void
    {
        Http::fake([BingAdsConfig::TOKEN_URL => function (Request $request): mixed {
            $data = $request->data();

            if (($data['grant_type'] ?? null) === 'authorization_code') {
                $this->codeExchanges[] = $data;

                return $this->codeExchangeStatus === Response::HTTP_OK
                    ? Http::response(['access_token' => 'access-1', 'expires_in' => 3600, 'refresh_token' => 'consented-refresh'])
                    : Http::response(['error' => 'invalid_grant'], $this->codeExchangeStatus);
            }

            $sent = $data['refresh_token'] ?? null;
            $this->refreshedWith[] = \is_string($sent) ? $sent : '';

            return Http::response(['access_token' => 'access-2', 'expires_in' => 3600, 'refresh_token' => 'rotated-after-consent']);
        }]);
    }

    /**
     * @return array<string, mixed>
     */
    private function storeConnection(string $refreshToken, string $seedToken): array
    {
        $this->app->make(BingAdsConnectionRepositoryInterface::class)->save(
            BingAdsConnectionDTO::seededFrom(new ApiKeyToken($seedToken), new ApiKeyToken($refreshToken)),
        );

        return $this->storedRow();
    }

    /**
     * @return array<string, mixed>
     */
    private function storedRow(): array
    {
        return (array) DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->sole();
    }

    private function issueState(): string
    {
        return $this->app->make(BingAdsStateStoreInterface::class)->issue();
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return TestResponse<Response>
     */
    private function hitCallback(array $query): TestResponse
    {
        return $this->get('/bingads/callback?' . \http_build_query($query));
    }
}
