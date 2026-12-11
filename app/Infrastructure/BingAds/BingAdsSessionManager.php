<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\BingAds\ValueObjects\BingAdsConnection;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateMalformedStringException;
use DateTimeImmutable;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class BingAdsSessionManager
{
    private const string SERVICE_NAME = 'Bing Ads';
    private const string CACHE_KEY = 'bingads:session';
    private const int DEFAULT_TTL_SECONDS = 3600;
    private const int REQUEST_TIMEOUT_SECONDS = 30;
    private const int TTL_BUFFER_SECONDS = 60;

    public function __construct(
        private readonly BingAdsConfig $config,
        private readonly LockableCacheInterface $cache,
        private readonly BingAdsConnectionRepositoryInterface $connections,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getSession(): BingAdsSession
    {
        /** @var BingAdsSession */
        return $this->cache->remember(
            self::CACHE_KEY,
            fn(): BingAdsSession => $this->refreshToken(),
            self::DEFAULT_TTL_SECONDS,
            static fn(mixed $cached): bool => ($cached instanceof BingAdsSession) && !$cached->isExpired(),
        );
    }

    public function invalidate(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function refreshToken(): BingAdsSession
    {
        try {
            $seedHash = \hash('sha256', $this->config->refreshToken);
            $data = $this->requestTokens($seedHash);

            $session = self::createSessionFromOAuth($data);
            $this->storeRotatedRefreshToken($data, $seedHash);

            return $session;
        } catch (RequestException $e) {
            $this->handleOAuthRequestException($e);
        } catch (ConnectionException $e) {
            Log::error(self::SERVICE_NAME . ' OAuth connection failed', [
                'error' => $e->getMessage(),
            ]);

            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
        } catch (Exception $e) {
            Log::error(self::SERVICE_NAME . ' OAuth unexpected error', [
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws CorruptApiKeyException
     */
    private function requestTokens(string $seedHash): array
    {
        $response = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)
            ->send('POST', BingAdsConfig::TOKEN_URL, [
                'form_params' => [
                    'client_id' => $this->config->clientId,
                    'client_secret' => $this->config->clientSecret,
                    'refresh_token' => $this->refreshTokenToSend($seedHash),
                    'grant_type' => 'refresh_token',
                    'scope' => 'https://ads.microsoft.com/msads.manage offline_access',
                ],
            ])
            ->throw();

        /** @var array<string, mixed> */
        return $response->json();
    }

    /**
     * The stored token is only trusted while it descends from the env token it was seeded with: a re-consent changes the env token, so the stored chain is dropped.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws CorruptApiKeyException
     */
    private function refreshTokenToSend(string $seedHash): string
    {
        $stored = $this->connections->find();

        if (($stored !== null) && \hash_equals($stored->seedTokenHash, $seedHash)) {
            return $stored->refreshToken->value;
        }

        return $this->config->refreshToken;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function storeRotatedRefreshToken(array $response, string $seedHash): void
    {
        $refreshToken = $response['refresh_token'] ?? null;

        if (!\is_string($refreshToken) || ($refreshToken === '')) {
            return;
        }

        try {
            $this->connections->save(new BingAdsConnection(new ApiKeyToken($refreshToken), $seedHash));
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException|KeyEncryptionFailedException $e) {
            // intentional: the access token is valid and Microsoft keeps the previous refresh token usable for a while, so a lost write must not fail the session.
            Log::critical(self::SERVICE_NAME . ' rotated refresh token was not stored; the next refresh reuses the previous token', [
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $response
     *
     * @throws InvalidApiResponseException
     * @throws DateMalformedStringException
     */
    private static function createSessionFromOAuth(array $response): BingAdsSession
    {
        $accessToken = $response['access_token'] ?? null;
        $expiresIn = $response['expires_in'] ?? null;

        if (!\is_string($accessToken) || ($accessToken === '')) {
            throw new InvalidApiResponseException(
                self::SERVICE_NAME,
                'OAuth response missing valid access_token',
            );
        }

        if (!\is_int($expiresIn) || ($expiresIn <= 0)) {
            throw new InvalidApiResponseException(
                self::SERVICE_NAME,
                'OAuth response missing valid expires_in',
            );
        }

        $effectiveTtl = \max(1, $expiresIn - self::TTL_BUFFER_SECONDS);
        $expiresAt = new DateTimeImmutable("+{$effectiveTtl} seconds");

        return new BingAdsSession($accessToken, $expiresAt);
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function handleOAuthRequestException(RequestException $e): never
    {
        $status = $e->response->status();

        // OAuth2 returns 400 for invalid_grant (expired refresh token)
        if (\in_array($status, [400, 401, 403], true)) {
            Log::error(self::SERVICE_NAME . ' OAuth authentication failed', [
                'status' => $status,
                'error' => $e->getMessage(),
                'response' => $e->response->json(),
            ]);

            throw new AuthenticationExpiredException(
                self::SERVICE_NAME,
                'Invalid credentials or refresh token expired. Re-authorize the application.',
                $e,
            );
        }

        Log::error(self::SERVICE_NAME . ' OAuth endpoint error', [
            'status' => $status,
            'error' => $e->getMessage(),
        ]);

        throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }
}
