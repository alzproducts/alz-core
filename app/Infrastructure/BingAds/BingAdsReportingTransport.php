<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Support\TransientLogThrottle;
use Exception;
use GuzzleHttp\ClientInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Microsoft\MsAds\Rest\Api\ReportingServiceApi;
use Microsoft\MsAds\Rest\Configuration;
use Microsoft\MsAds\Rest\Model\ReportingService\PollGenerateReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\PollGenerateReportResponse;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportRequestStatusType;
use Microsoft\MsAds\Rest\Model\ReportingService\SubmitGenerateReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\SubmitGenerateReportResponse;
use RuntimeException;

/**
 * Async Reporting API over the REST SDK: submit, poll until ready, download the zipped CSV.
 */
final readonly class BingAdsReportingTransport
{
    private const string SERVICE_NAME = BingAdsRestTransport::SERVICE_NAME;

    private const int DOWNLOAD_TIMEOUT_SECONDS = 120;

    public function __construct(
        private BingAdsRestTransport $rest,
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
        $response = $this->rest->call(
            static fn(ClientInterface $http, Configuration $configuration, string $environment): array => new ReportingServiceApi($http, $configuration, null, $environment)
                ->submitGenerateReportWithHttpInfo(new SubmitGenerateReportRequest(['ReportRequest' => $report])),
            SubmitGenerateReportResponse::class,
        );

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
                $this->logThrottle->logTransient(BingAdsRestTransport::SERVICE_KEY, self::SERVICE_NAME . ' report generation failed', ['requestId' => $requestId, 'attempts' => $attempt]);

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
            throw $this->rest->unexpectedError($e);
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
        $response = $this->rest->call(
            static fn(ClientInterface $http, Configuration $configuration, string $environment): array => new ReportingServiceApi($http, $configuration, null, $environment)
                ->pollGenerateReportWithHttpInfo(new PollGenerateReportRequest(['ReportRequestId' => $requestId])),
            PollGenerateReportResponse::class,
        );

        $status = $response->getReportRequestStatus();
        $url = $status?->getReportDownloadUrl();

        return [
            'status' => BingAdsRestTransport::stringOrNull($status?->getStatus()),
            'url' => \is_string($url) && $url !== '' ? $url : null,
        ];
    }
}
