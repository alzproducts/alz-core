<?php

/** @noinspection PhpUndefinedMethodInspection */

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Support\TransientLogThrottle;
use DateTimeImmutable;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Microsoft\BingAds\Auth\ApiEnvironment;
use Microsoft\BingAds\Auth\AuthorizationData;
use Microsoft\BingAds\Auth\OAuthDesktopMobileAuthCodeGrant;
use Microsoft\BingAds\Auth\OAuthTokens;
use Microsoft\BingAds\Auth\ServiceClient;
use Microsoft\BingAds\Auth\ServiceClientType;
use Microsoft\BingAds\V13\CustomerManagement\GetAccountRequest;
use Microsoft\BingAds\V13\Reporting\AccountThroughCampaignReportScope;
use Microsoft\BingAds\V13\Reporting\CampaignPerformanceReportColumn;
use Microsoft\BingAds\V13\Reporting\CampaignPerformanceReportRequest;
use Microsoft\BingAds\V13\Reporting\Date;
use Microsoft\BingAds\V13\Reporting\PollGenerateReportRequest;
use Microsoft\BingAds\V13\Reporting\ReportAggregation;
use Microsoft\BingAds\V13\Reporting\ReportFormat;
use Microsoft\BingAds\V13\Reporting\ReportRequestStatusType;
use Microsoft\BingAds\V13\Reporting\ReportTime;
use Microsoft\BingAds\V13\Reporting\SubmitGenerateReportRequest;
use RuntimeException;
use SoapClient;
use SoapFault;
use SoapVar;
use ZipArchive;

final class BingAdsTransport
{
    private const string SERVICE_NAME = 'Bing Ads';

    private const string SERVICE_KEY = 'bing-ads';

    private const array AUTH_ERROR_CODES = [
        105,
        106,
        109,
        123,
    ];

    private const array RATE_LIMIT_CODES = [
        117,
        207,
    ];

    /**
     * @var list<string>
     */
    private const array REPORT_COLUMNS = [
        CampaignPerformanceReportColumn::CampaignId,
        CampaignPerformanceReportColumn::CampaignName,
        CampaignPerformanceReportColumn::TimePeriod,
        CampaignPerformanceReportColumn::Spend,
        CampaignPerformanceReportColumn::Clicks,
        CampaignPerformanceReportColumn::Impressions,
        CampaignPerformanceReportColumn::Conversions,
    ];

    private const int POLL_INTERVAL_SECONDS = 10;

    private const int MAX_POLL_ATTEMPTS = 30;

    private const int DOWNLOAD_TIMEOUT_SECONDS = 120;

    public function __construct(
        private readonly BingAdsSessionManager $sessionManager,
        private readonly BingAdsConfig $config,
        private readonly TransientLogThrottle $logThrottle,
    ) {}

    /**
     * Note: SDK PHPDoc types this as AdvertiserAccount but returns stdClass at runtime.
     *
     * @return object{CurrencyCode: string, Id: int, Name: string}
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function getAccount(): object
    {
        try {
            $service = $this->createCustomerManagementService();

            $request = new GetAccountRequest();
            $request->AccountId = (int) $this->config->accountId;

            /** @var SoapClient $soapClient */
            $soapClient = $service->GetService();

            /** @var object{Account: object{CurrencyCode: string, Id: int, Name: string}} $response */
            $response = $soapClient->GetAccount($request);

            return $response->Account;
        } catch (SoapFault $e) {
            throw $this->handleSoapFault($e);
        } catch (Exception $e) {
            throw $this->handleServerError($e);
        }
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function getCampaignPerformanceReportCsv(DateRange $range): ?string
    {
        try {
            $service = $this->createReportingService();

            /** @var SoapClient $soapClient */
            $soapClient = $service->GetService();

            $reportRequestId = $this->submitReport($soapClient, $range);

            Log::info(self::SERVICE_NAME . ' report submitted', [
                'requestId' => $reportRequestId,
                'from' => $range->from->format('Y-m-d'),
                'to' => $range->to->format('Y-m-d'),
            ]);

            $downloadUrl = $this->pollUntilComplete($soapClient, $reportRequestId);

            if ($downloadUrl === null) {
                return null;
            }

            $zipContent = $this->downloadReport($downloadUrl);

            return self::extractCsvFromZip($zipContent);
        } /** @noinspection PhpRedundantCatchClauseInspection */ catch (SoapFault $e) {
            throw $this->handleSoapFault($e);
        } catch (AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            throw $e;
        } catch (Exception $e) {
            throw $this->handleServerError($e);
        }
    }

    /**
     * @throws SoapFault
     */
    private function submitReport(SoapClient $soapClient, DateRange $range): string
    {
        $reportRequest = $this->buildCampaignPerformanceReportRequest($range);

        $submitRequest = new SubmitGenerateReportRequest();
        $submitRequest->ReportRequest = $reportRequest;

        /** @var object{ReportRequestId: string} $response */
        $response = $soapClient->SubmitGenerateReport($submitRequest);

        return $response->ReportRequestId;
    }

    /**
     * Must wrap in SoapVar for proper SOAP serialization of derived type.
     */
    private function buildCampaignPerformanceReportRequest(DateRange $range): SoapVar
    {
        $report = new CampaignPerformanceReportRequest();
        $report->Format = ReportFormat::Csv;
        $report->ReportName = 'Campaign Performance Report';
        $report->ReturnOnlyCompleteData = true;
        $report->Aggregation = ReportAggregation::Daily;

        $report->Scope = new AccountThroughCampaignReportScope();
        $report->Scope->AccountIds = [(int) $this->config->accountId];
        $report->Scope->Campaigns = null;

        $report->Time = new ReportTime();
        $report->Time->CustomDateRangeStart = $this->createReportDate($range->from);
        $report->Time->CustomDateRangeEnd = $this->createReportDate($range->to);

        $report->Columns = self::REPORT_COLUMNS;

        return new SoapVar(
            $report,
            SOAP_ENC_OBJECT,
            'CampaignPerformanceReportRequest',
            'https://bingads.microsoft.com/Reporting/v13',
        );
    }

    private function createReportDate(DateTimeImmutable $dateTime): Date
    {
        $date = new Date();
        $date->Day = (int) $dateTime->format('d');
        $date->Month = (int) $dateTime->format('m');
        $date->Year = (int) $dateTime->format('Y');

        return $date;
    }

    /**
     * @throws SoapFault
     * @throws ExternalServiceUnavailableException
     */
    private function pollUntilComplete(SoapClient $soapClient, string $reportRequestId): ?string
    {
        $pollRequest = new PollGenerateReportRequest();
        $pollRequest->ReportRequestId = $reportRequestId;

        for ($attempt = 1; $attempt <= self::MAX_POLL_ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                \sleep(self::POLL_INTERVAL_SECONDS);
            }

            /** @var object{ReportRequestStatus: object{Status: string, ReportDownloadUrl: ?string}} $response */
            $response = $soapClient->PollGenerateReport($pollRequest);

            $status = $response->ReportRequestStatus->Status;

            if ($status === ReportRequestStatusType::Success) {
                $downloadUrl = $response->ReportRequestStatus->ReportDownloadUrl;

                Log::info(self::SERVICE_NAME . ' report ready', [
                    'requestId' => $reportRequestId,
                    'hasData' => $downloadUrl !== null,
                    'attempts' => $attempt,
                ]);

                // URL can be null if report has no data for the date range
                return $downloadUrl;
            }

            if ($status === ReportRequestStatusType::Error) {
                $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' report generation failed', [
                    'requestId' => $reportRequestId,
                    'attempts' => $attempt,
                ]);

                throw new ExternalServiceUnavailableException(
                    self::SERVICE_NAME,
                    previous: new RuntimeException('Report generation failed'),
                );
            }

            Log::debug(self::SERVICE_NAME . ' report pending', [
                'requestId' => $reportRequestId,
                'attempt' => $attempt,
            ]);
        }

        Log::warning(self::SERVICE_NAME . ' report polling timeout', [
            'requestId' => $reportRequestId,
            'attempts' => self::MAX_POLL_ATTEMPTS,
        ]);

        throw new ExternalServiceUnavailableException(
            self::SERVICE_NAME,
            retryAfter: 60,
            previous: new RuntimeException('Report generation timed out'),
        );
    }

    /**
     * @phpstan-ignore-next-line shipmonk.nonNormalizedType (specific exceptions documented for caller clarity)
     * @throws ConnectionException
     * @phpstan-ignore-next-line shipmonk.nonNormalizedType (specific exceptions documented for caller clarity)
     * @throws RequestException
     * @phpstan-ignore-next-line shipmonk.nonNormalizedType (specific exceptions documented for caller clarity)
     * @throws RuntimeException
     * @throws Exception
     */
    private function downloadReport(string $url): string
    {
        $response = Http::timeout(self::DOWNLOAD_TIMEOUT_SECONDS)
            ->send('GET', $url)
            ->throw();

        $content = $response->body();

        Log::info(self::SERVICE_NAME . ' report downloaded', [
            'size' => \mb_strlen($content),
        ]);

        return $content;
    }

    /**
     * @throws RuntimeException
     * @noinspection PhpInconsistentReturnPointsInspection
     */
    private static function extractCsvFromZip(string $zipContent): string
    {
        // ZipArchive requires file path, can't read from string directly
        $tempFile = \tempnam(\sys_get_temp_dir(), 'bing_report_');

        if ($tempFile === false) {
            throw new RuntimeException('Failed to create temporary file');
        }

        try {
            if (\file_put_contents($tempFile, $zipContent) === false) {
                throw new RuntimeException('Failed to write ZIP content');
            }

            $zip = new ZipArchive();
            $result = $zip->open($tempFile);

            if ($result !== true) {
                throw new RuntimeException("Failed to open ZIP (error: {$result})");
            }

            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $filename = $zip->getNameIndex($i);

                    if (($filename !== false) && \str_ends_with(\mb_strtolower($filename), '.csv')) {
                        $csv = $zip->getFromName($filename);

                        if ($csv === false) {
                            throw new RuntimeException("Failed to read CSV: {$filename}");
                        }

                        return $csv;
                    }
                }

                throw new RuntimeException('No CSV file found in ZIP');
            } finally {
                $zip->close();
            }
        } finally {
            \unlink($tempFile);
        }
    }

    /**
     * @throws Exception
     */
    private function createReportingService(): ServiceClient
    {
        $session = $this->sessionManager->getSession();
        $authorizationData = $this->buildAuthorizationData($session);

        $environment = ($this->config->environment === 'Production')
            ? ApiEnvironment::Production
            : ApiEnvironment::Sandbox;

        return new ServiceClient(
            ServiceClientType::ReportingVersion13,
            $authorizationData,
            $environment,
        );
    }

    /**
     * @throws Exception
     */
    private function createCustomerManagementService(): ServiceClient
    {
        $session = $this->sessionManager->getSession();
        $authorizationData = $this->buildAuthorizationData($session);

        $environment = ($this->config->environment === 'Production')
            ? ApiEnvironment::Production
            : ApiEnvironment::Sandbox;

        return new ServiceClient(
            ServiceClientType::CustomerManagementVersion13,
            $authorizationData,
            $environment,
        );
    }

    private function buildAuthorizationData(BingAdsSession $session): AuthorizationData
    {
        $oauthTokens = new OAuthTokens()
            ->withAccessToken($session->accessToken);

        $authentication = new OAuthDesktopMobileAuthCodeGrant()
            ->withOAuthTokens($oauthTokens);

        return new AuthorizationData()
            ->withAuthentication($authentication)
            ->withDeveloperToken($this->config->developerToken)
            ->withAccountId($this->config->accountId)
            ->withCustomerId($this->config->customerId);
    }

    private function handleSoapFault(SoapFault $e): AuthenticationExpiredException|ExternalServiceUnavailableException
    {
        $errorCode = self::extractErrorCode($e);

        if (\in_array($errorCode, self::AUTH_ERROR_CODES, true)) {
            return $this->handleAuthenticationFailure($e, $errorCode);
        }

        if (\in_array($errorCode, self::RATE_LIMIT_CODES, true)) {
            return $this->handleRateLimit($e);
        }

        return $this->handleServerError($e);
    }

    private static function extractErrorCode(SoapFault $e): ?int
    {
        if (!isset($e->detail) || !\is_object($e->detail)) {
            return null;
        }

        return self::extractFromApiFaultDetail($e->detail)
            ?? self::extractFromAdApiFaultDetail($e->detail);
    }

    /**
     * @param object{ApiFaultDetail?: object{OperationErrors?: object{OperationError?: object{Code?: int}|array<int, object{Code?: int}>}}} $detail
     */
    private static function extractFromApiFaultDetail(object $detail): ?int
    {
        if (!isset($detail->ApiFaultDetail->OperationErrors->OperationError)) {
            return null;
        }

        $operationError = $detail->ApiFaultDetail->OperationErrors->OperationError;
        $error = \is_array($operationError) ? ($operationError[0] ?? null) : $operationError;

        if ($error !== null && isset($error->Code)) {
            return (int) $error->Code; // @phpstan-ignore cast.useless (PHPDoc says int but runtime may differ)
        }

        return null;
    }

    /**
     * @param object{AdApiFaultDetail?: object{Errors?: object{AdApiError?: object{Code?: int}|array<int, object{Code?: int}>}}} $detail
     */
    private static function extractFromAdApiFaultDetail(object $detail): ?int
    {
        if (!isset($detail->AdApiFaultDetail->Errors->AdApiError)) {
            return null;
        }

        $adApiError = $detail->AdApiFaultDetail->Errors->AdApiError;
        $error = \is_array($adApiError) ? ($adApiError[0] ?? null) : $adApiError;

        if ($error !== null && isset($error->Code)) {
            return (int) $error->Code; // @phpstan-ignore cast.useless (PHPDoc says int but runtime may differ)
        }

        return null;
    }

    private function handleAuthenticationFailure(SoapFault $e, ?int $code): AuthenticationExpiredException
    {
        Log::error(self::SERVICE_NAME . ' authentication failed', [
            'code' => $code,
            'error' => $e->getMessage(),
        ]);

        $this->sessionManager->invalidate();

        return new AuthenticationExpiredException(
            self::SERVICE_NAME,
            $e->getMessage(),
            $e,
        );
    }

    private function handleRateLimit(SoapFault $e): ExternalServiceUnavailableException
    {
        Log::warning(self::SERVICE_NAME . ' rate limited', [
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, 60, $e);
    }

    private function handleServerError(Exception $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' error', [
            'type' => $e::class,
            'code' => $e->getCode(),
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

}
