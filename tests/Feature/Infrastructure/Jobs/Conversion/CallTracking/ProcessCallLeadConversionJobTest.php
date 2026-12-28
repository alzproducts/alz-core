<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\Conversion\CallTracking;

use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsConversionAdapter;
use App\Infrastructure\BingAds\BingAdsConversionClient;
use App\Infrastructure\BingAds\BingAdsConversionService;
use App\Infrastructure\BingAds\BingAdsConversionTransport;
use App\Infrastructure\GoogleAds\GoogleAdsConfig;
use App\Infrastructure\GoogleAds\GoogleAdsConversionAdapter;
use App\Infrastructure\GoogleAds\GoogleAdsConversionClient;
use App\Infrastructure\GoogleAds\GoogleAdsConversionService;
use App\Infrastructure\GoogleAds\GoogleAdsTransport;
use App\Infrastructure\Jobs\Conversion\CallTracking\ProcessCallLeadConversionJob;
use App\Infrastructure\Phone\PhoneNormalisationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\NullQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[CoversClass(ProcessCallLeadConversionJob::class)]
#[Group('bypass-finals')]
final class ProcessCallLeadConversionJobTest extends TestCase
{
    use DatabaseTransactions;

    private const string CALLER_PHONE = '+447700900123';

    private const string WITHHELD_CALLER_PHONE = '+266696687';

    private const string GCLID = 'CjwKCAjwTestGclid12345';

    private const string MSCLKID = 'cdd4afcccb1c9a4cad9544dd7e5006d5-1';

    private const string TRACKING_NUMBER = '+441632960777';

    #[Test]
    #[TestWith([AdPlatform::Google])]
    #[TestWith([AdPlatform::Bing])]
    public function withheld_caller_number_completes_on_the_first_attempt(AdPlatform $platform): void
    {
        $this->expectOneUploadTo($platform);
        $visitId = $this->insertVisit();
        $actionId = $this->insertAction($visitId, $platform);
        $job = new ProcessCallLeadConversionJob($visitId, $actionId, self::WITHHELD_CALLER_PHONE, $platform);

        $this->app->call([$job, 'handle']);

        $this->assertDatabaseHas('customer_service.call_tracking_actions', [
            'id' => $actionId,
            'status' => 'completed',
            'attempts' => 1,
            'error_message' => null,
        ]);
    }

    #[Test]
    public function the_queued_payload_does_not_expose_the_caller_phone(): void
    {
        $queue = new class extends NullQueue {
            public function payloadFor(object $job): string
            {
                return $this->createPayload($job, 'default');
            }
        };
        $queue->setContainer($this->app);

        $payload = $queue->payloadFor(new ProcessCallLeadConversionJob(
            visitId: '0193a3f0-0000-7000-8000-000000000001',
            actionId: '0193a3f0-0000-7000-8000-000000000002',
            callerPhone: self::CALLER_PHONE,
            platform: AdPlatform::Google,
        ));

        self::assertStringNotContainsString(self::CALLER_PHONE, $payload);
        self::assertStringNotContainsString('447700900123', $payload);
    }

    private function expectOneUploadTo(AdPlatform $platform): void
    {
        $googleTransport = Mockery::mock(GoogleAdsTransport::class);
        $bingTransport = Mockery::mock(BingAdsConversionTransport::class);
        match ($platform) {
            AdPlatform::Google => $googleTransport->expects('uploadClickConversion'),
            AdPlatform::Bing => $bingTransport->expects('applyOfflineConversion'),
        };

        $this->app->instance(AdPlatformAdapterResolverService::class, new AdPlatformAdapterResolverService([
            self::googleAdapter($googleTransport),
            self::bingAdapter($bingTransport),
        ]));
    }

    private static function googleAdapter(GoogleAdsTransport&MockInterface $transport): GoogleAdsConversionAdapter
    {
        $config = new GoogleAdsConfig(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            refreshToken: 'refresh-token',
            developerToken: 'developer-token',
            customerId: '1234567890',
            leadConversionActionId: '9000000001',
            quoteConversionActionId: '9000000002',
        );

        return new GoogleAdsConversionAdapter(new GoogleAdsConversionService(
            new GoogleAdsConversionClient($transport, $config),
            $config,
            new PhoneNormalisationService(),
        ));
    }

    private static function bingAdapter(BingAdsConversionTransport&MockInterface $transport): BingAdsConversionAdapter
    {
        $config = new BingAdsConfig(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            refreshToken: 'refresh-token',
            developerToken: 'developer-token',
            accountId: 'account-id',
            customerId: 'customer-id',
            offlineLeadConversionGoalName: 'Lead Received',
        );

        return new BingAdsConversionAdapter(new BingAdsConversionService(
            new BingAdsConversionClient($transport),
            $config,
            new PhoneNormalisationService(),
        ));
    }

    private function insertVisit(): string
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $id,
            'gclid' => self::GCLID,
            'msclkid' => self::MSCLKID,
            'marketing_consent_granted' => true,
            'tracking_number_shown' => self::TRACKING_NUMBER,
            'ip_address' => '127.0.0.1',
        ]);

        return $id;
    }

    private function insertAction(string $visitId, AdPlatform $platform): string
    {
        $id = Str::uuid()->toString();
        $callId = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_calls')->insert([
            'id' => $callId,
            'call_sid' => 'CA' . \str_replace('-', '', $callId),
            'tracking_number_dialled' => self::TRACKING_NUMBER,
            'caller_phone_number' => self::WITHHELD_CALLER_PHONE,
            'call_status' => 'initiated',
        ]);
        DB::table('customer_service.call_tracking_actions')->insert([
            'id' => $id,
            'call_tracking_visit_id' => $visitId,
            'call_tracking_call_id' => $callId,
            'ad_platform' => $platform->value,
            'status' => 'pending',
            'attempts' => 0,
        ]);

        return $id;
    }
}
