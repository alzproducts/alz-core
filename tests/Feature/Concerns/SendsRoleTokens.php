<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Domain\Access\ValueObjects\UserAccess;
use Illuminate\Support\Facades\Http;

trait SendsRoleTokens
{
    use SignsSupabaseTokens;
    use StubsUserAccess;

    private const string ROLE_TOKEN_KID = 'role-test-kid';

    private const string ROLE_TOKEN_JWKS_URL = 'https://test.supabase.co/auth/v1/.well-known/jwks.json';

    private string $roleTokenPrivatePem = '';

    protected function fakeSupabaseJwks(): void
    {
        $keyPair = $this->generateSupabaseKeyPair(self::ROLE_TOKEN_KID);
        $this->roleTokenPrivatePem = $keyPair['private_pem'];

        Http::fake([self::ROLE_TOKEN_JWKS_URL => Http::response($this->supabaseJwksBody($keyPair['jwk']))]);
    }

    protected function asRole(?string $roleName): static
    {
        $this->stubUserAccess(new UserAccess(isApproved: true, roleName: $roleName));

        return $this->withToken($this->signRoleToken());
    }

    /**
     * @param array<string, mixed> $claims
     */
    protected function signRoleToken(array $claims = []): string
    {
        return $this->signSupabaseToken($this->supabaseClaims($claims), $this->roleTokenPrivatePem, self::ROLE_TOKEN_KID);
    }
}
