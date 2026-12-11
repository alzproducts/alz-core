<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\BingAds;

use App\Application\Contracts\Access\ApiKeyCipherInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\BingAds\ValueObjects\BingAdsConnection;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\EloquentBingAdsConnectionRepository;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Persistence\Models\BingAds\BingAdsConnectionModel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentBingAdsConnectionRepository::class)]
final class EloquentBingAdsConnectionRepositoryTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'public.bing_ads_connections';

    private EloquentBingAdsConnectionRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::table(self::TABLE)->whereIn('environment', ['Production', 'Sandbox'])->delete();
        $this->repository = $this->repositoryFor('Production');
    }

    #[Test]
    public function it_round_trips_a_connection_with_the_refresh_token_encrypted_at_rest(): void
    {
        $this->repository->save(new BingAdsConnection(new ApiKeyToken('refresh-token-one'), 'seed-hash-one'));

        $row = DB::table(self::TABLE)->where('environment', 'Production')->sole();
        $this->assertIsString($row->encrypted_refresh_token);
        $this->assertNotSame('refresh-token-one', $row->encrypted_refresh_token);
        $this->assertStringNotContainsString('refresh-token-one', $row->encrypted_refresh_token);
        $this->assertSame(
            'refresh-token-one',
            $this->app->make(ApiKeyCipherInterface::class)->decrypt($row->encrypted_refresh_token)->value,
        );

        $found = $this->repository->findForSeed('seed-hash-one');

        $this->assertNotNull($found);
        $this->assertSame('refresh-token-one', $found->refreshToken->value);
        $this->assertSame('seed-hash-one', $found->seedTokenHash);
    }

    #[Test]
    public function it_keeps_one_row_per_environment_when_saving_a_rotated_token(): void
    {
        $this->repository->save(new BingAdsConnection(new ApiKeyToken('refresh-token-one'), 'seed-hash-one'));
        $this->repository->save(new BingAdsConnection(new ApiKeyToken('refresh-token-two'), 'seed-hash-two'));

        $this->assertSame(1, DB::table(self::TABLE)->where('environment', 'Production')->count());

        $found = $this->repository->findForSeed('seed-hash-two');
        $this->assertNotNull($found);
        $this->assertSame('refresh-token-two', $found->refreshToken->value);
        $this->assertSame('seed-hash-two', $found->seedTokenHash);
    }

    #[Test]
    public function it_returns_null_when_no_connection_is_stored(): void
    {
        $this->assertNull($this->repository->findForSeed('seed-hash-one'));
    }

    #[Test]
    public function it_ignores_a_connection_stored_for_another_environment(): void
    {
        DB::table(self::TABLE)->insert([
            'environment' => 'Sandbox',
            'encrypted_refresh_token' => 'sandbox-ciphertext',
            'seed_token_hash' => 'sandbox-seed-hash',
        ]);

        $this->assertNull($this->repository->findForSeed('sandbox-seed-hash'));
    }

    #[Test]
    public function it_returns_null_without_decrypting_a_row_from_another_seed_chain(): void
    {
        DB::table(self::TABLE)->insert([
            'environment' => 'Production',
            'encrypted_refresh_token' => 'ciphertext-from-a-retired-key',
            'seed_token_hash' => 'old-seed-hash',
        ]);

        $this->assertNull($this->repository->findForSeed('new-seed-hash'));
    }

    #[Test]
    public function the_model_uses_the_default_connection(): void
    {
        $this->assertNull((new BingAdsConnectionModel())->getConnectionName());
    }

    #[Test]
    public function the_table_has_rls_on_with_no_policy_and_no_supabase_role_grants(): void
    {
        $rls = DB::selectOne(
            "SELECT relrowsecurity FROM pg_class WHERE oid = 'public.bing_ads_connections'::regclass",
        );
        $policies = DB::selectOne(
            "SELECT count(*) AS total FROM pg_policy WHERE polrelid = 'public.bing_ads_connections'::regclass",
        );
        $grants = DB::select(
            "SELECT grantee FROM information_schema.role_table_grants
             WHERE table_schema = 'public' AND table_name = 'bing_ads_connections'
               AND grantee IN ('PUBLIC', 'anon', 'authenticated', 'service_role') AND grantee <> current_user",
        );

        $this->assertNotNull($rls);
        $this->assertTrue($rls->relrowsecurity);
        $this->assertNotNull($policies);
        $this->assertSame(0, $policies->total);
        $this->assertSame([], $grants);
    }

    private function repositoryFor(string $environment): EloquentBingAdsConnectionRepository
    {
        return new EloquentBingAdsConnectionRepository(
            $this->app->make(EloquentGateway::class),
            $this->app->make(ApiKeyCipherInterface::class),
            new BingAdsConfig(
                clientId: 'client-id',
                clientSecret: 'client-secret',
                refreshToken: 'env-refresh-token',
                developerToken: 'developer-token',
                accountId: '1',
                customerId: '2',
                environment: $environment,
            ),
        );
    }
}
