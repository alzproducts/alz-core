<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Application\Contracts\BingAds\BingAdsOAuthClientInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use Exception;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

final readonly class BingAdsOAuthClient implements BingAdsOAuthClientInterface
{
    private const string SERVICE_NAME = 'Bing Ads';

    private const int REQUEST_TIMEOUT_SECONDS = 30;

    public function __construct(
        private BingAdsConfig $config,
        private string $redirectUri,
    ) {}

    public function authorizationUrl(string $state): string
    {
        return BingAdsConfig::AUTHORIZE_URL . '?' . \http_build_query([
            'client_id' => $this->config->clientId,
            'response_type' => 'code',
            'response_mode' => 'query',
            'scope' => BingAdsConfig::SCOPE,
            'redirect_uri' => $this->redirectUri,
            'state' => $state,
            'prompt' => 'select_account',
        ], '', '&', \PHP_QUERY_RFC3986);
    }

    public function redirectUri(): string
    {
        return $this->redirectUri;
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function exchangeCode(#[SensitiveParameter] string $code): BingAdsConnectionDTO
    {
        $refreshToken = $this->postAuthorizationCodeGrant($code)['refresh_token'] ?? null;

        if (!\is_string($refreshToken) || ($refreshToken === '')) {
            throw new InvalidApiResponseException(self::SERVICE_NAME, 'OAuth response missing valid refresh_token');
        }

        return BingAdsConnectionDTO::seededFrom(new ApiKeyToken($this->config->refreshToken), new ApiKeyToken($refreshToken));
    }

    /**
     * @return array<mixed>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function postAuthorizationCodeGrant(#[SensitiveParameter] string $code): array
    {
        try {
            $body = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->send('POST', BingAdsConfig::TOKEN_URL, [
                    'form_params' => [
                        'client_id' => $this->config->clientId,
                        'client_secret' => $this->config->clientSecret,
                        'code' => $code,
                        'grant_type' => 'authorization_code',
                        'redirect_uri' => $this->redirectUri,
                        'scope' => BingAdsConfig::SCOPE,
                    ],
                ])
                ->throw()
                ->json();
        } catch (RequestException $e) {
            throw self::rejected($e);
        } catch (Exception $e) {
            Log::error(self::SERVICE_NAME . ' OAuth code exchange failed', ['exception' => $e::class, 'error' => $e->getMessage()]);

            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
        }

        return \is_array($body) ? $body : [];
    }

    private static function rejected(RequestException $e): AuthenticationExpiredException|ExternalServiceUnavailableException
    {
        $status = $e->response->status();
        $error = $e->response->json('error');

        Log::error(self::SERVICE_NAME . ' OAuth code exchange rejected', [
            'status' => $status,
            'error' => \is_string($error) ? $error : null,
        ]);

        // OAuth2 answers 400 invalid_grant for a code that is expired, used, or sent with another redirect_uri.
        return \in_array($status, [400, 401, 403], true)
            ? new AuthenticationExpiredException(self::SERVICE_NAME, 'Microsoft rejected the authorization code; run bingads:connect again', $e)
            : new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }
}
