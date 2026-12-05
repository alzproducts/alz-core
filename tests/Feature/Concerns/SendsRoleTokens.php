<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\Http;

trait SendsRoleTokens
{
    use SignsSupabaseTokens;

    private const string ROLE_TOKEN_KID = 'role-test-kid';

    private const string ROLE_TOKEN_JWKS_URL = 'https://test.supabase.co/auth/v1/.well-known/jwks.json';

    private string $roleTokenPrivatePem = '';

    protected function fakeSupabaseJwks(): void
    {
        $keyPair = $this->generateSupabaseKeyPair(self::ROLE_TOKEN_KID);
        $this->roleTokenPrivatePem = $keyPair['private_pem'];

        Http::fake([self::ROLE_TOKEN_JWKS_URL => Http::response($this->supabaseJwksBody($keyPair['jwk']))]);
    }

    protected function asRole(?string $roleName, bool $omitRoleName = false): static
    {
        $appMetadata = ['is_approved' => true];
        if (!$omitRoleName) {
            $appMetadata['role_name'] = $roleName;
        }

        $token = $this->signSupabaseToken(
            $this->supabaseClaims(['app_metadata' => $appMetadata]),
            $this->roleTokenPrivatePem,
            self::ROLE_TOKEN_KID,
        );

        return $this->withToken($token);
    }
}
