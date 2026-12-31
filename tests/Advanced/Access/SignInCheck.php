<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use App\Domain\Access\Exceptions\InvalidAccessTokenException;
use App\Domain\Access\ValueObjects\AccessTokenClaims;
use App\Infrastructure\Access\SupabaseAuthConfig;
use App\Infrastructure\Access\SupabaseJwksHttpTransport;
use App\Infrastructure\Access\SupabaseJwksKeySet;
use App\Infrastructure\Access\SupabaseJwtVerifier;
use App\Infrastructure\Support\LockableCache;
use App\Infrastructure\Support\ResilientCache;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Cache\CacheManager;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Psr\Log\NullLogger;

/**
 * The real token check with empty caches, over a stand-in that answers its key set fetches.
 */
final readonly class SignInCheck
{
    public const string ISSUER = self::PROJECT_URL . '/auth/v1';

    private const string PROJECT_URL = 'https://test.supabase.co';

    private const string KEY_SET_URL = self::ISSUER . '/.well-known/jwks.json';

    private function __construct(
        private SupabaseJwtVerifier $verifier,
        private Factory $http,
    ) {}

    public static function over(Application $application, string $publishedKeySet): self
    {
        $http = new Factory()->preventStrayRequests();
        $http->fake([self::KEY_SET_URL => Factory::response($publishedKeySet)]);
        Http::swap($http);

        $cache = new CacheManager($application);
        $logger = new NullLogger();
        $config = SupabaseAuthConfig::fromProjectUrl(self::PROJECT_URL, allowInsecureHttp: false);

        return new self(
            new SupabaseJwtVerifier($config, new SupabaseJwksKeySet(
                new SupabaseJwksHttpTransport($config, new TransientLogThrottle($cache, $logger)),
                new LockableCache($cache, $logger),
                new ResilientCache($cache, $logger),
                $cache,
            )),
            $http,
        );
    }

    /**
     * @return AccessTokenClaims|null null when the token is refused as invalid; any other error is thrown on
     */
    public function claimsOf(string $token): ?AccessTokenClaims
    {
        try {
            return $this->verifier->verify($token);
        } catch (InvalidAccessTokenException) {
            return null;
        }
    }

    public function fetches(): int
    {
        return $this->http->recorded()->count();
    }
}
