<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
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
    private const string TOKEN_STORE_NAME = 'Bing Ads token store';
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
     * Microsoft rotates the refresh token on every refresh and expires each one, so the
     * newest is stored and sent next time; the configured token is sent only to start a
     * chain, or to restart it after an operator changes the configured token. A
     * `bingads:connect` consent stores its token keyed to the configured token, so it is sent next.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function refreshToken(): BingAdsSession
    {
        $seedToken = new ApiKeyToken($this->config->refreshToken);

        [$session, $rotatedToken] = $this->requestToken($this->chooseRefreshToken($seedToken));

        if ($rotatedToken !== null) {
            $this->storeConnection(BingAdsConnectionDTO::seededFrom($seedToken, $rotatedToken));
        }

        return $session;
    }

    /**
     * A stored token that no longer decrypts falls back to the configured token, so a
     * re-consent still recovers the connection, as it does for an expired grant.
     *
     * @throws ExternalServiceUnavailableException
     */
    private function chooseRefreshToken(ApiKeyToken $seedToken): ApiKeyToken
    {
        try {
            $stored = $this->connections->find();
        } catch (CorruptApiKeyException $e) {
            Log::error(self::SERVICE_NAME . ' stored refresh token cannot be decrypted; sending the configured token', [
                'error' => $e->getMessage(),
            ]);

            return $seedToken;
        } catch (DatabaseUnavailableException $e) {
            throw $e;
        } catch (DatabaseExceptionInterface $e) {
            throw self::tokenStoreUnavailable($e);
        }

        return (($stored !== null) && $stored->isSeededFrom($seedToken)) ? $stored->refreshToken : $seedToken;
    }

    /**
     * @return array{BingAdsSession, ApiKeyToken|null} the session and the rotated refresh token, when one was returned
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function requestToken(ApiKeyToken $refreshToken): array
    {
        try {
            $data = $this->postRefreshGrant($refreshToken);
            $rotated = $data['refresh_token'] ?? null;

            return [
                self::createSessionFromOAuth($data),
                (\is_string($rotated) && ($rotated !== '')) ? new ApiKeyToken($rotated) : null,
            ];
        } catch (RequestException $e) {
            $this->handleOAuthRequestException($e);
        } catch (Exception $e) {
            throw self::tokenRequestUnavailable($e);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    private function postRefreshGrant(ApiKeyToken $refreshToken): array
    {
        /** @var array<string, mixed> */
        return Http::timeout(self::REQUEST_TIMEOUT_SECONDS)
            ->send('POST', BingAdsConfig::TOKEN_URL, [
                'form_params' => [
                    'client_id' => $this->config->clientId,
                    'client_secret' => $this->config->clientSecret,
                    'refresh_token' => $refreshToken->value,
                    'grant_type' => 'refresh_token',
                    'scope' => BingAdsConfig::SCOPE,
                ],
            ])
            ->throw()
            ->json();
    }

    private static function tokenRequestUnavailable(Exception $e): ExternalServiceUnavailableException
    {
        if ($e instanceof ConnectionException) {
            Log::error(self::SERVICE_NAME . ' OAuth connection failed', ['error' => $e->getMessage()]);
        } else {
            Log::error(self::SERVICE_NAME . ' OAuth unexpected error', [
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    private function storeConnection(BingAdsConnectionDTO $connection): void
    {
        try {
            $this->connections->save($connection);
        } catch (DatabaseUnavailableException $e) {
            throw $e;
        } catch (DatabaseExceptionInterface|KeyEncryptionFailedException $e) {
            throw self::tokenStoreUnavailable($e);
        }
    }

    private static function tokenStoreUnavailable(DatabaseExceptionInterface|KeyEncryptionFailedException $e): ExternalServiceUnavailableException
    {
        Log::error(self::TOKEN_STORE_NAME . ' failed', [
            'exception' => $e::class,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::TOKEN_STORE_NAME, previous: $e);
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
            throw self::authenticationExpired($e);
        }

        Log::error(self::SERVICE_NAME . ' OAuth endpoint error', [
            'status' => $status,
            'error' => $e->getMessage(),
        ]);

        throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    private static function authenticationExpired(RequestException $e): AuthenticationExpiredException
    {
        $message = $e->response->json('error_description');

        Log::error(self::SERVICE_NAME . ' OAuth authentication failed', [
            'status' => $e->response->status(),
            'error' => $e->getMessage(),
            'response_message' => \is_string($message) ? $message : 'No message provided',
        ]);

        return new AuthenticationExpiredException(
            self::SERVICE_NAME,
            'Invalid credentials or refresh token expired. Re-consent with php artisan bingads:connect.',
            $e,
        );
    }
}
