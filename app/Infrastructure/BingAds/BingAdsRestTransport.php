<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use Exception;
use Illuminate\Support\Facades\Log;
use Microsoft\MsAds\Rest\ApiException as RestApiException;
use Microsoft\MsAds\Rest\Auth\ApiEnvironment;
use Microsoft\MsAds\Rest\Auth\AuthorizationData;
use Microsoft\MsAds\Rest\Auth\OAuthDesktopMobileAuthCodeGrant;
use Microsoft\MsAds\Rest\Auth\OAuthTokens;
use Microsoft\MsAds\Rest\Configuration;
use Stringable;

/**
 * Runs one REST SDK call with the current session and turns its faults into domain exceptions.
 */
final readonly class BingAdsRestTransport
{
    public const string SERVICE_NAME = 'Bing Ads REST';

    public const string SERVICE_KEY = 'bing-ads-rest';

    public function __construct(
        private BingAdsSessionManager $sessionManager,
        private BingAdsConfig $config,
        private TransientLogThrottle $logThrottle,
    ) {}

    /**
     * @template T of object
     *
     * @param Closure(Configuration, string): array<mixed> $operation an SDK call returning its response, status code and headers, given the configuration and host environment
     * @param class-string<T> $expected
     *
     * @return T
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function call(Closure $operation, string $expected): object
    {
        $configuration = $this->configuration();
        $environment = $this->config->environment === 'Production' ? ApiEnvironment::PRODUCTION : ApiEnvironment::SANDBOX;

        try {
            $result = $operation($configuration, $environment);
        } catch (RestApiException $e) {
            throw $this->handleStatus($e->getCode(), $e->getMessage(), $e);
        } catch (Exception $e) {
            throw $this->unexpectedError($e);
        }

        return $this->unwrap($result, $expected);
    }

    public function unexpectedError(Exception $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' unexpected error', [
            'exception' => $e::class,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    /**
     * SDK enum getters return the wrapper or the raw string, depending on how the model was hydrated.
     */
    public static function stringOrNull(mixed $value): ?string
    {
        return \is_string($value) || $value instanceof Stringable ? (string) $value : null;
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function configuration(): Configuration
    {
        $session = $this->sessionManager->getSession();

        $authentication = new OAuthDesktopMobileAuthCodeGrant()
            ->withOAuthTokens(new OAuthTokens()->withAccessToken($session->accessToken));

        $configuration = new Configuration();
        $configuration->setAuthorizationData(
            new AuthorizationData()
                ->withAuthentication($authentication)
                ->withDeveloperToken($this->config->developerToken)
                ->withAccountId($this->config->accountId)
                ->withCustomerId($this->config->customerId),
        );

        return $configuration;
    }

    /**
     * The SDK returns, rather than throws, an ApplicationFault for 400, 401, 403 and 500.
     *
     * @template T of object
     *
     * @param array<mixed> $result
     * @param class-string<T> $expected
     *
     * @return T
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     */
    private function unwrap(array $result, string $expected): object
    {
        $response = $result[0] ?? null;
        if ($response instanceof $expected) {
            return $response;
        }

        $statusCode = $result[1] ?? 0;

        throw $this->handleStatus(\is_int($statusCode) ? $statusCode : 0, 'API returned a fault', null);
    }

    private function handleStatus(int $statusCode, string $message, ?RestApiException $previous): AuthenticationExpiredException|ExternalServiceUnavailableException|InvalidApiRequestException
    {
        $context = ['status' => $statusCode, 'error' => $message];

        if ($statusCode === 400) {
            Log::error(self::SERVICE_NAME . ' API rejected request', $context);

            return new InvalidApiRequestException(self::SERVICE_NAME, $message, $previous);
        }

        if (\in_array($statusCode, [401, 403], true)) {
            Log::error(self::SERVICE_NAME . ' authentication failed', $context);
            $this->sessionManager->invalidate();

            return new AuthenticationExpiredException(self::SERVICE_NAME, $message, $previous);
        }

        if ($statusCode === 429) {
            Log::warning(self::SERVICE_NAME . ' rate limited', $context);

            return new ExternalServiceUnavailableException(self::SERVICE_NAME, 60, $previous);
        }

        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API error', $context);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $previous);
    }
}
