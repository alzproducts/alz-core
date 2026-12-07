<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Support\TransientLogThrottle;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Microsoft\MsAds\Rest\Api\ReportingServiceApi;
use Microsoft\MsAds\Rest\ApiException as RestApiException;
use Microsoft\MsAds\Rest\Auth\ApiEnvironment;
use Microsoft\MsAds\Rest\Auth\AuthorizationData;
use Microsoft\MsAds\Rest\Auth\OAuthDesktopMobileAuthCodeGrant;
use Microsoft\MsAds\Rest\Auth\OAuthTokens;
use Microsoft\MsAds\Rest\Configuration;
use Microsoft\MsAds\Rest\Model\ReportingService\PollGenerateReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\PollGenerateReportResponse;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportRequestStatusType;
use Microsoft\MsAds\Rest\Model\ReportingService\SubmitGenerateReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\SubmitGenerateReportResponse;
use RuntimeException;
use Stringable;

/**
 * Async Reporting API over the REST SDK: submit, poll until ready, download the zipped CSV.
 */
final readonly class BingAdsReportingTransport
{
    private const string SERVICE_NAME = 'Bing Ads REST';

    private const string SERVICE_KEY = 'bing-ads-rest';

    private const int DOWNLOAD_TIMEOUT_SECONDS = 120;

    public function __construct(
        private BingAdsSessionManager $sessionManager,
        private BingAdsConfig $config,
        private TransientLogThrottle $logThrottle,
    ) {}

    /**
     * @return string the report request id
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function submitReport(ReportRequest $report): string
    {
        $api = $this->createReportingApi();

        try {
            $result = $api->submitGenerateReportWithHttpInfo(new SubmitGenerateReportRequest(['ReportRequest' => $report]));
        } catch (RestApiException $e) {
            throw $this->handleStatus($e->getCode(), $e->getMessage(), $e);
        } catch (Exception $e) {
            throw $this->handleServerError($e);
        }

        $response = $this->unwrap($result, SubmitGenerateReportResponse::class);

        $requestId = $response->getReportRequestId();
        if (!\is_string($requestId) || $requestId === '') {
            throw new InvalidApiResponseException(self::SERVICE_NAME, 'Report submission returned no request id');
        }

        Log::info(self::SERVICE_NAME . ' report submitted', ['requestId' => $requestId]);

        return $requestId;
    }

    /**
     * @return string|null the download URL, or null when the report has no rows
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function awaitReportDownloadUrl(string $requestId): ?string
    {
        for ($attempt = 1; $attempt <= $this->config->reportPollMaxAttempts; $attempt++) {
            if ($attempt > 1) {
                \sleep($this->config->reportPollIntervalSeconds);
            }

            $status = $this->pollStatus($requestId);

            if ($status['status'] === ReportRequestStatusType::SUCCESS) {
                Log::info(self::SERVICE_NAME . ' report ready', ['requestId' => $requestId, 'hasData' => $status['url'] !== null, 'attempts' => $attempt]);

                return $status['url'];
            }

            if ($status['status'] === ReportRequestStatusType::ERROR) {
                $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' report generation failed', ['requestId' => $requestId, 'attempts' => $attempt]);

                throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: new RuntimeException('Report generation failed'));
            }
        }

        Log::warning(self::SERVICE_NAME . ' report polling timeout', ['requestId' => $requestId, 'attempts' => $this->config->reportPollMaxAttempts]);

        throw new ExternalServiceUnavailableException(self::SERVICE_NAME, 60, new RuntimeException('Report generation timed out'));
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function downloadReportCsv(string $url): string
    {
        try {
            $zip = Http::timeout(self::DOWNLOAD_TIMEOUT_SECONDS)->get($url)->throw()->body();

            return BingAdsReportArchive::extractCsv($zip);
        } catch (Exception $e) {
            throw $this->handleServerError($e);
        }
    }

    /**
     * @return array{status: string|null, url: string|null}
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function pollStatus(string $requestId): array
    {
        $api = $this->createReportingApi();

        try {
            $result = $api->pollGenerateReportWithHttpInfo(new PollGenerateReportRequest(['ReportRequestId' => $requestId]));
        } catch (RestApiException $e) {
            throw $this->handleStatus($e->getCode(), $e->getMessage(), $e);
        } catch (Exception $e) {
            throw $this->handleServerError($e);
        }

        $response = $this->unwrap($result, PollGenerateReportResponse::class);

        $status = $response->getReportRequestStatus();
        $url = $status?->getReportDownloadUrl();

        return [
            'status' => self::stringOrNull($status?->getStatus()),
            'url' => \is_string($url) && $url !== '' ? $url : null,
        ];
    }

    /**
     * SDK enum getters return the wrapper or the raw string, depending on how the model was hydrated.
     */
    private static function stringOrNull(mixed $value): ?string
    {
        return \is_string($value) || $value instanceof Stringable ? (string) $value : null;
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

        throw $this->handleStatus(\is_int($statusCode) ? $statusCode : 0, 'Reporting API returned a fault', null);
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function createReportingApi(): ReportingServiceApi
    {
        $session = $this->sessionManager->getSession();

        $authentication = new OAuthDesktopMobileAuthCodeGrant()
            ->withOAuthTokens(new OAuthTokens()->withAccessToken($session->accessToken));

        $authorizationData = new AuthorizationData()
            ->withAuthentication($authentication)
            ->withDeveloperToken($this->config->developerToken)
            ->withAccountId($this->config->accountId)
            ->withCustomerId($this->config->customerId);

        $configuration = new Configuration();
        $configuration->setAuthorizationData($authorizationData);

        $environment = $this->config->environment === 'Production' ? ApiEnvironment::PRODUCTION : ApiEnvironment::SANDBOX;

        return new ReportingServiceApi(null, $configuration, null, $environment);
    }

    private function handleStatus(int $statusCode, string $message, ?RestApiException $previous): AuthenticationExpiredException|ExternalServiceUnavailableException|InvalidApiRequestException
    {
        $context = ['status' => $statusCode, 'error' => $message];

        if ($statusCode === 400) {
            Log::error(self::SERVICE_NAME . ' API rejected report request', $context);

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

    private function handleServerError(Exception $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' unexpected error', [
            'exception' => $e::class,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }
}
