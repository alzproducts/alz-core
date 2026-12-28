<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Conversion;

use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Application\Conversion\UseCases\ProcessLeadConversionUseCase;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\GoogleAds\GoogleAdsConfig;
use App\Infrastructure\GoogleAds\GoogleAdsConversionAdapter;
use App\Infrastructure\GoogleAds\GoogleAdsConversionClient;
use App\Infrastructure\GoogleAds\GoogleAdsConversionService;
use App\Infrastructure\GoogleAds\GoogleAdsTransport;
use App\Infrastructure\Phone\PhoneNormalisationService;
use App\Infrastructure\Support\TransientLogThrottle;
use Carbon\CarbonImmutable;
use Google\Ads\GoogleAds\Lib\V25\GoogleAdsClient as SdkGoogleAdsClient;
use Google\Ads\GoogleAds\V25\Errors\ConversionUploadErrorEnum\ConversionUploadError;
use Google\Ads\GoogleAds\V25\Services\Client\ConversionUploadServiceClient;
use Google\Ads\GoogleAds\V25\Services\UploadClickConversionsResponse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\Support\GoogleAds\BuildsPartialFailures;
use Tests\TestCase;

#[CoversClass(ProcessLeadConversionUseCase::class)]
#[CoversClass(GoogleAdsTransport::class)]
final class ProcessLeadConversionTooRecentClickTest extends TestCase
{
    use BuildsPartialFailures;
    use DatabaseTransactions;

    private const string ACTIONS = 'customer_service.contact_submission_actions';

    private const string GCLID = 'CjwKCAjwTestGclid12345';

    #[Test]
    public function a_lead_with_a_too_recent_click_waits_six_hours(): void
    {
        $this->freezeSecond();
        $this->googleRefusesTheClickAsTooRecent();
        $submissionId = $this->insertSubmission();
        $actionId = $this->insertLeadAction($submissionId);

        try {
            $this->app->make(ProcessLeadConversionUseCase::class)->execute($submissionId, $actionId, AdPlatform::Google);
            self::fail('Expected ExternalServiceUnavailableException');
        } catch (ExternalServiceUnavailableException $e) {
            self::assertSame(21600, $e->retryAfter);
        }

        $row = DB::table(self::ACTIONS)->where('id', $actionId)->first(['status', 'attempts', 'next_attempt_at']);
        self::assertInstanceOf(stdClass::class, $row);
        self::assertSame('pending', $row->status);
        self::assertSame(1, $row->attempts);
        self::assertSame(
            CarbonImmutable::now()->getTimestamp() + 21600,
            CarbonImmutable::parse($row->next_attempt_at)->getTimestamp(),
        );
    }

    private function googleRefusesTheClickAsTooRecent(): void
    {
        $response = new UploadClickConversionsResponse();
        $response->setPartialFailureError(
            self::statusWithPackedFailure('Errors in mutate operation.', ConversionUploadError::TOO_RECENT_EVENT),
        );

        $serviceClient = Mockery::mock(ConversionUploadServiceClient::class);
        $serviceClient->expects('uploadClickConversions')->andReturn($response);
        $sdkClient = Mockery::mock(SdkGoogleAdsClient::class);
        $sdkClient->expects('getConversionUploadServiceClient')->andReturn($serviceClient);

        $config = new GoogleAdsConfig(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            refreshToken: 'refresh-token',
            developerToken: 'developer-token',
            customerId: '1234567890',
            leadConversionActionId: '111',
            quoteConversionActionId: '222',
        );
        $transport = new GoogleAdsTransport($sdkClient, $config, $this->app->make(TransientLogThrottle::class));

        $this->app->instance(AdPlatformAdapterResolverService::class, new AdPlatformAdapterResolverService([
            new GoogleAdsConversionAdapter(new GoogleAdsConversionService(
                new GoogleAdsConversionClient($transport, $config),
                $config,
                new PhoneNormalisationService(),
            )),
        ]));
    }

    private function insertSubmission(): string
    {
        $id = Str::uuid()->toString();

        DB::table('public_ingest.contact_submissions')->insert([
            'id' => $id,
            'name' => 'Too Recent Click',
            'email' => 'too-recent-click@example.com',
            'reason' => ContactReason::cases()[0]->value,
            'message' => 'Same-day enquiry',
            'client_timestamp' => CarbonImmutable::now()->toIso8601String(),
            'ip_address' => '127.0.0.1',
            'gclid' => self::GCLID,
        ]);

        return $id;
    }

    private function insertLeadAction(string $submissionId): string
    {
        $id = Str::uuid()->toString();

        DB::table(self::ACTIONS)->insert([
            'id' => $id,
            'contact_submission_id' => $submissionId,
            'action_type' => 'lead_received',
            'ad_platform' => 'google',
            'status' => 'pending',
            'attempts' => 0,
        ]);

        return $id;
    }
}
