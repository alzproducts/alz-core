<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\CallTracking\UseCases;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Application\Conversion\CallTracking\UseCases\HandleCallLeadConversionFailureUseCase;
use App\Application\Conversion\CallTracking\UseCases\ProcessCallLeadConversionUseCase;
use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\ValueObjects\IpAddress;
use App\Domain\ValueObjects\Uuid;
use ArrayObject;
use Closure;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use Tests\TestCase;
use Throwable;

#[CoversClass(ProcessCallLeadConversionUseCase::class)]
final class ProcessCallLeadConversionUseCaseTest extends TestCase
{
    private const string VISIT_ID = '11111111-1111-4111-8111-111111111111';

    private const string ACTION_ID = '22222222-2222-4222-8222-222222222222';

    private const string CLAIM_TOKEN = '33333333-3333-4333-8333-333333333333';

    private const string GCLID = 'CjwKCAjwTestGclid12345';

    private const string MSCLKID = 'cdd4afcccb1c9a4cad9544dd7e5006d5-1';

    private const string CALLER_PHONE = '+447911123456';

    private const string VISIT_TIME = '2026-05-01T09:30:00+00:00';

    private const string CALL_TIME = '2026-05-02T14:05:00+00:00';

    private CallTrackingVisitRepositoryInterface&MockInterface $visitRepository;

    private CallTrackingActionRepositoryInterface&MockInterface $actionRepository;

    /** @var ArrayObject<int, array{AdPlatform, ConversionType, ConversionUploadDTO}> */
    private ArrayObject $uploads;

    private LoggerInterface&MockInterface $logger;

    private ?Throwable $uploadFailure = null;

    private ProcessCallLeadConversionUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->visitRepository = Mockery::mock(CallTrackingVisitRepositoryInterface::class);
        $this->actionRepository = Mockery::mock(CallTrackingActionRepositoryInterface::class);
        $this->actionRepository->allows('findCallTime')
            ->with(self::ACTION_ID)
            ->andReturn(new DateTimeImmutable(self::CALL_TIME))
            ->byDefault();
        $this->uploads = new ArrayObject();
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new ProcessCallLeadConversionUseCase(
            visitRepository: $this->visitRepository,
            actionRepository: $this->actionRepository,
            adapterResolver: new AdPlatformAdapterResolverService([
                $this->recordingAdapter(AdPlatform::Google),
                $this->recordingAdapter(AdPlatform::Bing),
            ]),
            failureHandler: new HandleCallLeadConversionFailureUseCase($this->actionRepository, $this->logger),
            logger: $this->logger,
        );
    }

    #[Test]
    public function skips_an_action_it_cannot_claim(): void
    {
        $this->actionRepository->expects('claim')->with(self::ACTION_ID)->andReturnNull();
        $this->visitRepository->shouldNotReceive('findById');

        $this->execute();

        self::assertCount(0, $this->uploads);
    }

    #[Test]
    public function fails_an_action_past_the_attempt_limit_without_uploading(): void
    {
        $this->expectClaim(attempts: 6);
        $this->expectFailClaim('Attempt limit exceeded');

        $this->execute();

        self::assertCount(0, $this->uploads);
    }

    #[Test]
    public function returns_a_transient_failure_to_pending_and_rethrows_with_the_backoff_delay(): void
    {
        $this->expectClaim(attempts: 2);
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->uploadFailure = new ExternalServiceUnavailableException('Google Ads');
        $this->actionRepository->expects('returnToPending')
            ->with(self::ACTION_ID, self::CLAIM_TOKEN, 300)
            ->andReturn(ClaimedWrite::Written);

        try {
            $this->execute();
            self::fail('Expected ExternalServiceUnavailableException');
        } catch (ExternalServiceUnavailableException $e) {
            self::assertSame(300, $e->retryAfter);
            self::assertSame($this->uploadFailure, $e->getPrevious());
        }
    }

    #[Test]
    public function fails_the_action_on_a_transient_failure_of_the_last_attempt(): void
    {
        $this->expectClaim(attempts: 5);
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->uploadFailure = new ExternalServiceUnavailableException('Google Ads');
        $this->expectFailClaim('Retries exhausted: External service unavailable');

        $this->execute();
    }

    #[Test]
    public function fails_a_rejected_upload_on_the_first_attempt_with_its_own_message(): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->uploadFailure = new InvalidApiRequestException('Google Ads');
        $this->expectFailClaim($this->uploadFailure->getMessage());

        $this->expectExceptionObject($this->uploadFailure);

        $this->execute();
    }

    #[Test]
    public function swallows_a_failure_when_another_job_has_taken_the_claim(): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->uploadFailure = new ExternalServiceUnavailableException('Google Ads');
        $this->actionRepository->expects('returnToPending')->andReturn(ClaimedWrite::ClaimLost);
        $this->logger->expects('warning')->with('Call lead conversion action claim lost — write skipped', [
            'visit_id' => self::VISIT_ID,
            'action_id' => self::ACTION_ID,
        ]);

        $this->execute();
    }

    #[Test]
    public function uploads_a_google_lead_with_the_visit_click_id_and_caller_phone(): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')
            ->with(Mockery::on(static fn(Uuid $id): bool => $id->value === self::VISIT_ID))
            ->andReturn(self::visit());
        $this->actionRepository->expects('completeClaim')->with(self::ACTION_ID, self::CLAIM_TOKEN)->andReturn(ClaimedWrite::Written);

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);

        self::assertCount(1, $this->uploads);
        [$platform, $type, $data] = $this->uploads[0];
        self::assertSame(AdPlatform::Google, $platform);
        self::assertSame(ConversionType::LeadReceived, $type);
        self::assertSame(self::GCLID, $data->clickId);
        self::assertSame(self::CALLER_PHONE, $data->phone);
        self::assertNull($data->email);
        self::assertNull($data->value);
    }

    #[Test]
    #[TestWith([AdPlatform::Google])]
    #[TestWith([AdPlatform::Bing])]
    public function uploads_the_call_time_not_the_visit_time(AdPlatform $platform): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->actionRepository->expects('completeClaim')->andReturn(ClaimedWrite::Written);

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, $platform);

        self::assertCount(1, $this->uploads);
        self::assertSame($platform, $this->uploads[0][0]);
        self::assertSame(self::CALL_TIME, $this->uploads[0][2]->convertedAt->format(DATE_ATOM));
    }

    #[Test]
    public function routes_to_the_requested_platform_adapter(): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->actionRepository->expects('completeClaim')->with(self::ACTION_ID, self::CLAIM_TOKEN)->andReturn(ClaimedWrite::Written);

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Bing);

        self::assertSame(AdPlatform::Bing, $this->uploads[0][0]);
        self::assertSame(self::MSCLKID, $this->uploads[0][2]->clickId);
    }

    #[Test]
    public function throws_insufficient_data_when_the_visit_has_no_click_id_for_the_platform(): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')->andReturn(self::visit(gclid: null));
        $this->expectFailClaim(Mockery::type('string'));

        try {
            $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);
            self::fail('Expected InsufficientDataException');
        } catch (InsufficientDataException $e) {
            self::assertSame('a click ID for the ad platform conversion upload', $e->requirement);
        }

        self::assertCount(0, $this->uploads);
    }

    #[Test]
    public function fails_an_action_with_no_linked_call_without_uploading(): void
    {
        $this->expectClaim();
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->actionRepository->expects('findCallTime')->with(self::ACTION_ID)->andReturnNull();
        $this->expectFailClaim(Mockery::type('string'));

        try {
            $this->execute();
            self::fail('Expected InsufficientDataException');
        } catch (InsufficientDataException $e) {
            self::assertSame('a linked call for the conversion time', $e->requirement);
        }

        self::assertCount(0, $this->uploads);
    }

    private function execute(): void
    {
        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);
    }

    private function expectClaim(int $attempts = 1): void
    {
        $this->actionRepository->expects('claim')->with(self::ACTION_ID)->andReturn(new ActionClaimDTO(
            token: self::CLAIM_TOKEN,
            attempts: $attempts,
            externalId: null,
            createdAt: new DateTimeImmutable('2026-05-01T10:00:00+00:00'),
        ));
    }

    private function expectFailClaim(mixed $message): void
    {
        $this->actionRepository->expects('failClaim')
            ->with(self::ACTION_ID, self::CLAIM_TOKEN, $message)
            ->andReturn(ClaimedWrite::Written);
    }

    private static function visit(?string $gclid = self::GCLID): CallTrackingVisit
    {
        return new CallTrackingVisit(
            attribution: new MarketingAttribution(gclid: $gclid, msclkid: self::MSCLKID),
            marketingConsentGranted: true,
            trackingNumberShown: PhoneNumberE164::from('+441234567890'),
            ipAddress: IpAddress::from('127.0.0.1'),
            userAgent: null,
            id: new Uuid(self::VISIT_ID),
            createdAt: new DateTimeImmutable(self::VISIT_TIME),
        );
    }

    private function recordingAdapter(AdPlatform $platform): AdPlatformConversionAdapterInterface
    {
        return new readonly class ($platform, $this->uploads, fn(): ?Throwable => $this->uploadFailure) implements AdPlatformConversionAdapterInterface {
            /**
             * @param ArrayObject<int, array{AdPlatform, ConversionType, ConversionUploadDTO}> $uploads
             * @param Closure(): ?Throwable $failure
             */
            public function __construct(private AdPlatform $platform, private ArrayObject $uploads, private Closure $failure) {}

            public function platform(): AdPlatform
            {
                return $this->platform;
            }

            public function supports(ConversionType $type): bool
            {
                return true;
            }

            public function extractUnvalidatedClickId(MarketingAttribution $attribution): ?string
            {
                return $this->platform === AdPlatform::Google ? $attribution->gclid : $attribution->msclkid;
            }

            public function upload(ConversionType $type, ConversionUploadDTO $data): void
            {
                $this->uploads[] = [$this->platform, $type, $data];
                $failure = ($this->failure)();
                if ($failure !== null) {
                    throw $failure;
                }
            }
        };
    }
}
