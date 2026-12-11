<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\BingAds;

use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\BingAds\ValueObjects\BingAdsConnection;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsSessionManager;
use App\Infrastructure\BingAds\EloquentBingAdsConnectionRepository;
use App\Infrastructure\Persistence\EloquentGateway;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BingAdsSessionManager::class)]
final class BingAdsSessionManagerTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'public.bing_ads_connections';

    private BingAdsConnectionRepositoryInterface $connections;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::table(self::TABLE)->where('environment', 'Production')->delete();
        $this->connections = $this->repository($this->config('env-refresh-token'));
    }

    #[Test]
    public function the_next_refresh_sends_the_rotated_token_instead_of_the_env_value(): void
    {
        Http::fake([
            BingAdsConfig::TOKEN_URL => Http::sequence()
                ->push($this->tokenResponse('rotated-token-one'))
                ->push($this->tokenResponse('rotated-token-two')),
        ]);
        $manager = $this->manager($this->config('env-refresh-token'));

        $manager->getSession();
        $manager->getSession();

        $sent = $this->sentRefreshTokens();
        $this->assertSame(['env-refresh-token', 'rotated-token-one'], $sent);
    }

    #[Test]
    public function with_nothing_stored_the_refresh_sends_the_env_token_and_stores_the_returned_one(): void
    {
        Http::fake([BingAdsConfig::TOKEN_URL => Http::response($this->tokenResponse('rotated-token-one'))]);

        $session = $this->manager($this->config('env-refresh-token'))->getSession();

        $this->assertSame('access-token', $session->accessToken);
        $this->assertSame(['env-refresh-token'], $this->sentRefreshTokens());

        $stored = $this->connections->findForSeed(\hash('sha256', 'env-refresh-token'));
        $this->assertNotNull($stored);
        $this->assertSame('rotated-token-one', $stored->refreshToken->value);
        $this->assertSame(\hash('sha256', 'env-refresh-token'), $stored->seedTokenHash);
    }

    #[Test]
    public function the_stored_refresh_token_is_encrypted_at_rest(): void
    {
        Http::fake([BingAdsConfig::TOKEN_URL => Http::response($this->tokenResponse('rotated-token-one'))]);

        $this->manager($this->config('env-refresh-token'))->getSession();

        $row = DB::table(self::TABLE)->where('environment', 'Production')->sole();
        $this->assertIsString($row->encrypted_refresh_token);
        $this->assertNotSame('rotated-token-one', $row->encrypted_refresh_token);
        $this->assertStringNotContainsString('rotated-token-one', $row->encrypted_refresh_token);
        $this->assertSame(
            'rotated-token-one',
            $this->app->make(ApiKeyCipherInterface::class)->decrypt($row->encrypted_refresh_token)->value,
        );
    }

    #[Test]
    public function an_invalid_grant_throws_and_leaves_the_stored_token_untouched(): void
    {
        $this->connections->save(new BingAdsConnection(
            new ApiKeyToken('stored-token'),
            \hash('sha256', 'env-refresh-token'),
        ));
        Http::fake([
            BingAdsConfig::TOKEN_URL => Http::response(
                ['error' => 'invalid_grant', 'error_description' => 'AADSTS70000: The refresh token has expired'],
                400,
            ),
        ]);

        try {
            $this->manager($this->config('env-refresh-token'))->getSession();
            $this->fail('Expected AuthenticationExpiredException');
        } catch (AuthenticationExpiredException) {
            $this->assertSame(['stored-token'], $this->sentRefreshTokens());
        }

        $stored = $this->connections->findForSeed(\hash('sha256', 'env-refresh-token'));
        $this->assertNotNull($stored);
        $this->assertSame('stored-token', $stored->refreshToken->value);
        $this->assertSame(\hash('sha256', 'env-refresh-token'), $stored->seedTokenHash);
    }

    #[Test]
    public function a_changed_env_token_wins_over_the_stored_chain_and_its_returned_token_replaces_it(): void
    {
        $this->connections->save(new BingAdsConnection(
            new ApiKeyToken('stored-token'),
            \hash('sha256', 'old-env-refresh-token'),
        ));
        Http::fake([BingAdsConfig::TOKEN_URL => Http::response($this->tokenResponse('reconsented-rotated-token'))]);

        $this->manager($this->config('new-env-refresh-token'))->getSession();

        $this->assertSame(['new-env-refresh-token'], $this->sentRefreshTokens());

        $stored = $this->connections->findForSeed(\hash('sha256', 'new-env-refresh-token'));
        $this->assertNotNull($stored);
        $this->assertSame('reconsented-rotated-token', $stored->refreshToken->value);
        $this->assertSame(\hash('sha256', 'new-env-refresh-token'), $stored->seedTokenHash);
        $this->assertSame(1, DB::table(self::TABLE)->where('environment', 'Production')->count());
    }

    #[Test]
    public function a_reconsent_is_not_blocked_by_an_undecryptable_row_from_the_old_chain(): void
    {
        DB::table(self::TABLE)->insert([
            'environment' => 'Production',
            'encrypted_refresh_token' => 'ciphertext-from-a-retired-key',
            'seed_token_hash' => \hash('sha256', 'old-env-refresh-token'),
        ]);
        Http::fake([BingAdsConfig::TOKEN_URL => Http::response($this->tokenResponse('reconsented-rotated-token'))]);

        $this->manager($this->config('new-env-refresh-token'))->getSession();

        $this->assertSame(['new-env-refresh-token'], $this->sentRefreshTokens());
        $this->assertSame(
            'reconsented-rotated-token',
            $this->connections->findForSeed(\hash('sha256', 'new-env-refresh-token'))?->refreshToken->value,
        );
    }

    #[Test]
    public function a_response_without_a_refresh_token_stores_nothing(): void
    {
        Http::fake([BingAdsConfig::TOKEN_URL => Http::response($this->tokenResponse(null))]);

        $this->manager($this->config('env-refresh-token'))->getSession();

        $this->assertNull($this->connections->findForSeed(\hash('sha256', 'env-refresh-token')));
    }

    /**
     * @return list<string>
     */
    private function sentRefreshTokens(): array
    {
        $sent = [];

        Http::assertSent(static function (Request $request) use (&$sent): bool {
            if ($request->url() === BingAdsConfig::TOKEN_URL) {
                /** @var string $token */
                $token = $request->data()['refresh_token'];
                $sent[] = $token;
            }

            return true;
        });

        return $sent;
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenResponse(?string $refreshToken): array
    {
        return \array_filter([
            'access_token' => 'access-token',
            'expires_in' => 3600,
            'refresh_token' => $refreshToken,
        ], static fn(mixed $value): bool => $value !== null);
    }

    private function config(string $refreshToken): BingAdsConfig
    {
        return new BingAdsConfig(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            refreshToken: $refreshToken,
            developerToken: 'developer-token',
            accountId: '1',
            customerId: '2',
        );
    }

    private function repository(BingAdsConfig $config): BingAdsConnectionRepositoryInterface
    {
        return new EloquentBingAdsConnectionRepository(
            $this->app->make(EloquentGateway::class),
            $this->app->make(ApiKeyCipherInterface::class),
            $config,
        );
    }

    private function manager(BingAdsConfig $config): BingAdsSessionManager
    {
        return new BingAdsSessionManager($config, $this->uncachedLockableCache(), $this->repository($config));
    }

    private function uncachedLockableCache(): LockableCacheInterface
    {
        return new class implements LockableCacheInterface {
            #[Override]
            public function forget(string $key): void {}

            #[Override]
            public function remember(string $key, Closure $factory, int $ttl, ?Closure $validator = null): mixed
            {
                return $factory();
            }

            #[Override]
            public function rememberOrStale(string $key, Closure $factory, int $ttl, ?Closure $validator = null): mixed
            {
                return $factory();
            }
        };
    }
}
