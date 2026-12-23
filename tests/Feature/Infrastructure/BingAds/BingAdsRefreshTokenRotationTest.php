<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\BingAds;

use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsSessionManager;
use App\Infrastructure\BingAds\EloquentBingAdsConnectionRepository;
use App\Infrastructure\Persistence\EloquentGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BingAdsSessionManager::class)]
#[CoversClass(EloquentBingAdsConnectionRepository::class)]
final class BingAdsRefreshTokenRotationTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'public.bing_ads_connections';

    private const string ENVIRONMENT = 'Sandbox';

    /** @var list<string> */
    private array $sentRefreshTokens = [];

    private bool $rejectWithInvalidGrant = false;

    private bool $omitRefreshToken = false;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->delete();
        Http::fake([BingAdsConfig::TOKEN_URL => function (Request $request) {
            $sent = $request->data()['refresh_token'] ?? null;
            $this->sentRefreshTokens[] = \is_string($sent) ? $sent : '';

            if ($this->rejectWithInvalidGrant) {
                return Http::response([
                    'error' => 'invalid_grant',
                    'error_description' => 'AADSTS70000: The provided grant has expired.',
                ], 400);
            }

            $n = \count($this->sentRefreshTokens);

            if ($this->omitRefreshToken) {
                return Http::response(['access_token' => "access-{$n}", 'expires_in' => 3600]);
            }

            return Http::response([
                'access_token' => "access-{$n}",
                'expires_in' => 3600,
                'refresh_token' => "rotated-{$n}",
            ]);
        }]);
    }

    #[Test]
    public function the_next_refresh_sends_the_rotated_token_rather_than_the_configured_one(): void
    {
        $manager = $this->sessionManager('env-token-a');

        $this->refresh($manager);
        $this->refresh($manager);

        $this->assertSame(['env-token-a', 'rotated-1'], $this->sentRefreshTokens);
        $this->assertSame('rotated-2', $this->storedRefreshToken());
    }

    #[Test]
    public function with_no_stored_token_the_configured_token_is_sent_and_the_returned_token_stored(): void
    {
        $this->assertSame(0, DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->count());

        $session = $this->refresh($this->sessionManager('env-token-a'));

        $this->assertSame('access-1', $session);
        $this->assertSame(['env-token-a'], $this->sentRefreshTokens);
        $this->assertSame('rotated-1', $this->storedRefreshToken());
    }

    #[Test]
    public function the_stored_refresh_token_is_ciphertext_that_the_cipher_decrypts(): void
    {
        $this->refresh($this->sessionManager('env-token-a'));

        $row = DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->sole();
        $this->assertIsString($row->encrypted_refresh_token);
        $this->assertNotSame('rotated-1', $row->encrypted_refresh_token);
        $this->assertStringNotContainsString('rotated-1', $row->encrypted_refresh_token);
        $this->assertSame(
            'rotated-1',
            $this->app->make(ApiKeyCipherInterface::class)->decrypt($row->encrypted_refresh_token)->value,
        );
    }

    #[Test]
    public function an_invalid_grant_throws_authentication_expired_and_keeps_the_stored_token(): void
    {
        $manager = $this->sessionManager('env-token-a');
        $this->refresh($manager);
        $ciphertextBefore = $this->storedCiphertext();
        $this->rejectWithInvalidGrant = true;

        try {
            $this->refresh($manager);
            $this->fail('Expected AuthenticationExpiredException');
        } catch (AuthenticationExpiredException) {
        }

        $this->assertSame(['env-token-a', 'rotated-1'], $this->sentRefreshTokens);
        $this->assertSame($ciphertextBefore, $this->storedCiphertext());
        $this->assertSame('rotated-1', $this->storedRefreshToken());
    }

    #[Test]
    public function a_changed_configured_token_restarts_the_chain_from_the_new_value(): void
    {
        $this->refresh($this->sessionManager('env-token-a'));
        $this->refresh($this->sessionManager('env-token-a'));

        $reconsented = $this->sessionManager('env-token-b');
        $this->refresh($reconsented);
        $this->refresh($reconsented);

        $this->assertSame(['env-token-a', 'rotated-1', 'env-token-b', 'rotated-3'], $this->sentRefreshTokens);
        $this->assertSame('rotated-4', $this->storedRefreshToken());
    }

    #[Test]
    public function a_response_without_a_refresh_token_keeps_the_stored_chain(): void
    {
        $manager = $this->sessionManager('env-token-a');
        $this->refresh($manager);
        $this->omitRefreshToken = true;

        $this->assertSame('access-2', $this->refresh($manager));
        $this->refresh($manager);

        $this->assertSame(['env-token-a', 'rotated-1', 'rotated-1'], $this->sentRefreshTokens);
        $this->assertSame('rotated-1', $this->storedRefreshToken());
    }

    #[Test]
    public function a_database_outage_reading_the_token_is_thrown_on_unchanged(): void
    {
        $outage = new DatabaseUnavailableException(retryAfter: 30);
        $connections = Mockery::mock(BingAdsConnectionRepositoryInterface::class);
        $connections->expects('find')->andThrow($outage);

        try {
            $this->refresh($this->sessionManager('env-token-a', $connections));
            $this->fail('Expected the outage');
        } catch (ExternalServiceUnavailableException $e) {
            $this->assertSame('Database', $e->serviceName);
            $this->assertSame($outage, $e);
        }

        $this->assertSame([], $this->sentRefreshTokens);
    }

    private function sessionManager(string $configuredRefreshToken, ?BingAdsConnectionRepositoryInterface $connections = null): BingAdsSessionManager
    {
        $config = new BingAdsConfig(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            refreshToken: $configuredRefreshToken,
            developerToken: 'developer-token',
            accountId: '123',
            customerId: '456',
            environment: self::ENVIRONMENT,
        );

        return new BingAdsSessionManager(
            $config,
            $this->app->make(LockableCacheInterface::class),
            $connections ?? $this->repository(),
        );
    }

    private function repository(): BingAdsConnectionRepositoryInterface
    {
        return new EloquentBingAdsConnectionRepository(
            $this->app->make(EloquentGateway::class),
            $this->app->make(ApiKeyCipherInterface::class),
            self::ENVIRONMENT,
        );
    }

    private function refresh(BingAdsSessionManager $manager): string
    {
        $manager->invalidate();

        return $manager->getSession()->accessToken;
    }

    private function storedCiphertext(): string
    {
        $row = DB::table(self::TABLE)->where('environment', self::ENVIRONMENT)->sole();
        $this->assertIsString($row->encrypted_refresh_token);

        return $row->encrypted_refresh_token;
    }

    private function storedRefreshToken(): string
    {
        $found = $this->repository()->find();
        $this->assertNotNull($found);

        return $found->refreshToken->value;
    }
}
