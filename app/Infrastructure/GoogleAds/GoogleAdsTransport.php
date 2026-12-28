<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Support\RetryAfterParser;
use App\Infrastructure\Support\TransientLogThrottle;
use Google\Ads\GoogleAds\Lib\V25\GoogleAdsClient as SdkGoogleAdsClient;
use Google\Ads\GoogleAds\Util\V25\GoogleAdsFailures;
use Google\Ads\GoogleAds\V25\Errors\GoogleAdsError;
use Google\Ads\GoogleAds\V25\Services\SearchGoogleAdsRequest;
use Google\Ads\GoogleAds\V25\Services\UploadClickConversionsRequest;
use Google\Ads\GoogleAds\V25\Services\UploadClickConversionsResponse;
use Google\ApiCore\ApiException;
use Google\ApiCore\PagedListResponse;
use Google\Rpc\Code;
use Google\Rpc\Status;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class GoogleAdsTransport
{
    private const string SERVICE_NAME = 'Google Ads';

    private const string SERVICE_KEY = 'google-ads';

    private const string ALREADY_UPLOADED_CODE = 'CLICK_CONVERSION_ALREADY_EXISTS';

    private const string CLICK_TOO_RECENT_CODE = 'TOO_RECENT_EVENT';

    private const int CLICK_TOO_RECENT_RETRY_SECONDS = 6 * 3600;

    public function __construct(
        private SdkGoogleAdsClient $sdkClient,
        private GoogleAdsConfig $config,
        private TransientLogThrottle $logThrottle,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     */
    public function search(string $query): PagedListResponse
    {
        try {
            $request = $this->createSearchRequest($query);

            return $this->sdkClient->getGoogleAdsServiceClient()->search($request);
        } catch (ApiException $e) {
            throw $this->handleApiException($e);
        }
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function uploadClickConversion(UploadClickConversionsRequest $request): void
    {
        try {
            $response = $this->sdkClient
                ->getConversionUploadServiceClient()
                ->uploadClickConversions($request);

            $this->handlePartialFailure($response);
        } catch (ApiException $e) {
            throw $this->handleApiException($e);
        }
    }

    private function createSearchRequest(string $query): SearchGoogleAdsRequest
    {
        $request = new SearchGoogleAdsRequest();
        $request->setCustomerId($this->config->customerId);
        $request->setQuery($query);
        // Note: Page size is fixed at 10000 by the API; explicit setting not supported

        return $request;
    }

    private function handleApiException(ApiException $e): AuthenticationExpiredException|ExternalServiceUnavailableException
    {
        return match ($e->getCode()) {
            Code::RESOURCE_EXHAUSTED => $this->handleRateLimit($e),
            Code::PERMISSION_DENIED, Code::UNAUTHENTICATED => $this->handleAuthenticationFailure($e),
            default => $this->handleServerError($e),
        };
    }

    private function handleRateLimit(ApiException $e): ExternalServiceUnavailableException
    {
        $retryAfter = $this->extractRetryAfter($e);

        Log::warning(self::SERVICE_NAME . ' API rate limited', [
            'retry_after' => $retryAfter,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, $retryAfter, $e);
    }

    private function handleAuthenticationFailure(ApiException $e): AuthenticationExpiredException
    {
        $detailedMessage = $this->extractGoogleAdsErrorMessage($e);

        Log::error(self::SERVICE_NAME . ' API authentication failed', [
            'code' => $e->getCode(),
            'error' => $detailedMessage,
        ]);

        return new AuthenticationExpiredException(self::SERVICE_NAME, $detailedMessage, $e);
    }

    private function handleServerError(ApiException $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API error', [
            'code' => $e->getCode(),
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    private function extractGoogleAdsErrorMessage(ApiException $e): string
    {
        $decoded = \json_decode($e->getMessage(), true);

        if (! \is_array($decoded)) {
            return $e->getMessage();
        }

        /** @var mixed $errorCode */
        $errorCode = \data_get($decoded, 'details.0.errors.0.errorCode', []);
        /** @var mixed $errorMessage */
        $errorMessage = \data_get($decoded, 'details.0.errors.0.message', '');

        $specificCode = 'UNKNOWN';
        if (\is_array($errorCode) && ($errorCode !== [])) {
            $firstValue = \reset($errorCode);
            if (\is_string($firstValue)) {
                $specificCode = $firstValue;
            }
        }

        $errorMessage = \is_string($errorMessage) ? $errorMessage : '';

        if ($errorMessage !== '') {
            return "{$specificCode} - {$errorMessage}";
        }

        /** @var mixed $topMessage */
        $topMessage = \data_get($decoded, 'message', '');

        if (\is_string($topMessage) && ($topMessage !== '')) {
            return $topMessage;
        }

        return $e->getMessage();
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     */
    private function handlePartialFailure(UploadClickConversionsResponse $response): void
    {
        $error = $response->getPartialFailureError();

        if ($error === null || $error->getCode() === 0) {
            return;
        }

        $codeNames = self::decodeErrorCodeNames($error);

        if ($codeNames->consistsOnlyOf(self::ALREADY_UPLOADED_CODE)) {
            Log::info(self::SERVICE_NAME . ' conversion already uploaded — treating as success', [
                'message' => $error->getMessage(),
            ]);

            return;
        }

        if ($codeNames->consistsOnlyOf(self::CLICK_TOO_RECENT_CODE)) {
            throw self::handleTooRecentClick($error);
        }

        Log::error(self::SERVICE_NAME . ' conversion upload partial failure', [
            'code' => $error->getCode(),
            'message' => $error->getMessage(),
        ]);

        throw new InvalidApiRequestException(self::SERVICE_NAME, $codeNames->appendTo($error->getMessage()));
    }

    private static function handleTooRecentClick(Status $error): ExternalServiceUnavailableException
    {
        Log::info(self::SERVICE_NAME . ' click too recent — retrying later', [
            'code' => $error->getCode(),
            'retry_after' => self::CLICK_TOO_RECENT_RETRY_SECONDS,
            'message' => $error->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, self::CLICK_TOO_RECENT_RETRY_SECONDS);
    }

    private static function decodeErrorCodeNames(Status $error): GoogleAdsErrorCodeNames
    {
        try {
            $failures = GoogleAdsFailures::fromStatus($error);
        } catch (Throwable) {
            $failures = [];
        }

        $decoded = [];
        $undecodableCount = 0;

        foreach ($failures as $failure) {
            foreach ($failure->getErrors() as $failureError) {
                $codeName = self::extractErrorCodeName($failureError);

                if ($codeName === null) {
                    $undecodableCount++;
                } else {
                    $decoded[] = $codeName;
                }
            }
        }

        return new GoogleAdsErrorCodeNames($decoded, $undecodableCount);
    }

    /**
     * The ErrorCode oneof spans every Google Ads error family, so its proto3 JSON form
     * ({"conversionUploadError":"UNPARSEABLE_GCLID"}) is the version-proof way to read the
     * set case name without branching across ~180 typed accessors.
     */
    private static function extractErrorCodeName(GoogleAdsError $failureError): ?string
    {
        $errorCode = $failureError->getErrorCode();

        if ($errorCode === null) {
            return null;
        }

        try {
            $json = $errorCode->serializeToJsonString();
        } catch (Throwable) {
            $json = '';
        }

        /** @var mixed $decoded */
        $decoded = \json_decode($json, true);

        if (! \is_array($decoded)) {
            return null;
        }

        /** @var mixed $codeName */
        $codeName = \reset($decoded);

        return \is_string($codeName) ? $codeName : null;
    }

    private function extractRetryAfter(ApiException $e): ?int
    {
        $metadata = $e->getMetadata();
        $retryAfterValue = $metadata['retry-after'] ?? null;

        return RetryAfterParser::parse(
            (\is_int($retryAfterValue) || \is_string($retryAfterValue)) ? $retryAfterValue : null,
        );
    }
}
