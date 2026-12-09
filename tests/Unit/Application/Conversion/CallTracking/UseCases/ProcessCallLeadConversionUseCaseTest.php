<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Application\Conversion\CallTracking\UseCases\ProcessCallLeadConversionUseCase;
use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\CallTracking\Enums\CallTrackingActionStatus;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\ValueObjects\IpAddress;
use App\Domain\ValueObjects\Uuid;
use ArrayObject;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ProcessCallLeadConversionUseCase::class)]
final class ProcessCallLeadConversionUseCaseTest extends TestCase
{
    private const string VISIT_ID = '11111111-1111-4111-8111-111111111111';

    private const string ACTION_ID = '22222222-2222-4222-8222-222222222222';

    private const string GCLID = 'CjwKCAjwTestGclid12345';

    private const string MSCLKID = 'cdd4afcccb1c9a4cad9544dd7e5006d5-1';

    private const string CALLER_PHONE = '+447911123456';

    private CallTrackingVisitRepositoryInterface&MockInterface $visitRepository;

    private CallTrackingActionRepositoryInterface&MockInterface $actionRepository;

    /** @var ArrayObject<int, array{AdPlatform, ConversionType, ConversionUploadDTO}> */
    private ArrayObject $uploads;

    private ProcessCallLeadConversionUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->visitRepository = Mockery::mock(CallTrackingVisitRepositoryInterface::class);
        $this->actionRepository = Mockery::mock(CallTrackingActionRepositoryInterface::class);
        $this->uploads = new ArrayObject();

        $this->useCase = new ProcessCallLeadConversionUseCase(
            visitRepository: $this->visitRepository,
            actionRepository: $this->actionRepository,
            adapterResolver: new AdPlatformAdapterResolverService([
                $this->recordingAdapter(AdPlatform::Google),
                $this->recordingAdapter(AdPlatform::Bing),
            ]),
            logger: Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
        );
    }

    /**
     * @return array<string, array{CallTrackingActionStatus}>
     */
    public static function terminalStatuses(): array
    {
        return [
            'completed' => [CallTrackingActionStatus::Completed],
            'failed' => [CallTrackingActionStatus::Failed],
        ];
    }

    #[Test]
    #[DataProvider('terminalStatuses')]
    public function skips_an_action_that_is_already_terminal(CallTrackingActionStatus $status): void
    {
        $this->actionRepository->expects('getStatus')->with(self::ACTION_ID)->andReturn($status);
        $this->actionRepository->shouldNotReceive('incrementAttempts');
        $this->actionRepository->shouldNotReceive('markProcessing');
        $this->actionRepository->shouldNotReceive('markCompleted');
        $this->visitRepository->shouldNotReceive('findById');

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);

        self::assertCount(0, $this->uploads);
    }

    #[Test]
    public function uploads_a_google_lead_with_the_visit_click_id_time_and_caller_phone(): void
    {
        $this->expectClaimed(CallTrackingActionStatus::Pending);
        $this->visitRepository->expects('findById')
            ->with(Mockery::on(static fn(Uuid $id): bool => $id->value === self::VISIT_ID))
            ->andReturn(self::visit());
        $this->actionRepository->expects('markCompleted')->with(self::ACTION_ID, null);

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);

        self::assertCount(1, $this->uploads);
        [$platform, $type, $data] = $this->uploads[0];
        self::assertSame(AdPlatform::Google, $platform);
        self::assertSame(ConversionType::LeadReceived, $type);
        self::assertSame(self::GCLID, $data->clickId);
        self::assertSame(self::CALLER_PHONE, $data->phone);
        self::assertNull($data->email);
        self::assertNull($data->value);
        self::assertSame('2026-05-01T09:30:00+00:00', $data->convertedAt->format(DATE_ATOM));
    }

    #[Test]
    public function routes_to_the_requested_platform_adapter(): void
    {
        $this->expectClaimed(null);
        $this->visitRepository->expects('findById')->andReturn(self::visit());
        $this->actionRepository->expects('markCompleted')->with(self::ACTION_ID, null);

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Bing);

        self::assertSame(AdPlatform::Bing, $this->uploads[0][0]);
        self::assertSame(self::MSCLKID, $this->uploads[0][2]->clickId);
    }

    #[Test]
    public function throws_insufficient_data_when_the_visit_has_no_click_id_for_the_platform(): void
    {
        $this->expectClaimed(CallTrackingActionStatus::Processing);
        $this->visitRepository->expects('findById')->andReturn(self::visit(gclid: null));
        $this->actionRepository->shouldNotReceive('markCompleted');

        try {
            $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);
            self::fail('Expected InsufficientDataException');
        } catch (InsufficientDataException $e) {
            self::assertSame('a click ID for the ad platform conversion upload', $e->requirement);
        }

        self::assertCount(0, $this->uploads);
    }

    #[Test]
    public function throws_insufficient_data_when_the_visit_has_no_timestamp(): void
    {
        $this->expectClaimed(CallTrackingActionStatus::Pending);
        $this->visitRepository->expects('findById')->andReturn(self::visit(createdAt: null));
        $this->actionRepository->shouldNotReceive('markCompleted');

        try {
            $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CALLER_PHONE, AdPlatform::Google);
            self::fail('Expected InsufficientDataException');
        } catch (InsufficientDataException $e) {
            self::assertSame('a visit timestamp for conversion time', $e->requirement);
        }

        self::assertCount(0, $this->uploads);
    }

    private function expectClaimed(?CallTrackingActionStatus $status): void
    {
        $this->actionRepository->expects('getStatus')->with(self::ACTION_ID)->andReturn($status);
        $this->actionRepository->expects('incrementAttempts')->with(self::ACTION_ID);
        $this->actionRepository->expects('markProcessing')->with(self::ACTION_ID);
    }

    private static function visit(
        ?string $gclid = self::GCLID,
        ?DateTimeImmutable $createdAt = new DateTimeImmutable('2026-05-01T09:30:00+00:00'),
    ): CallTrackingVisit {
        return new CallTrackingVisit(
            attribution: new MarketingAttribution(gclid: $gclid, msclkid: self::MSCLKID),
            marketingConsentGranted: true,
            trackingNumberShown: PhoneNumberE164::from('+441234567890'),
            ipAddress: IpAddress::from('127.0.0.1'),
            userAgent: null,
            id: new Uuid(self::VISIT_ID),
            createdAt: $createdAt,
        );
    }

    private function recordingAdapter(AdPlatform $platform): AdPlatformConversionAdapterInterface
    {
        return new readonly class ($platform, $this->uploads) implements AdPlatformConversionAdapterInterface {
            /**
             * @param ArrayObject<int, array{AdPlatform, ConversionType, ConversionUploadDTO}> $uploads
             */
            public function __construct(private AdPlatform $platform, private ArrayObject $uploads) {}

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
            }
        };
    }
}
