<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\UseCases;

use App\Application\ClaimedActions\Services\ClaimedActionRunnerService;
use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Application\Conversion\UseCases\ProcessLeadConversionUseCase;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Data\InsufficientDataException;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ProcessLeadConversionUseCase::class)]
final class ProcessLeadConversionUseCaseTest extends TestCase
{
    private const string SUBMISSION_ID = '11111111-1111-4111-8111-111111111111';

    private const string ACTION_ID = '22222222-2222-4222-8222-222222222222';

    private const string CLAIM_TOKEN = '33333333-3333-4333-8333-333333333333';

    private const string GCLID = 'CjwKCAjwTestGclid12345';

    private const string EMAIL = 'customer@example.com';

    private ContactSubmissionRepositoryInterface&MockInterface $submissionRepository;

    private ContactSubmissionActionRepositoryInterface&MockInterface $actionRepository;

    private AdPlatformConversionAdapterInterface&MockInterface $googleAdapter;

    private AdPlatformConversionAdapterInterface&MockInterface $bingAdapter;

    private ProcessLeadConversionUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->submissionRepository = Mockery::mock(ContactSubmissionRepositoryInterface::class);
        $this->actionRepository = Mockery::mock(ContactSubmissionActionRepositoryInterface::class);
        $logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->googleAdapter = Mockery::mock(AdPlatformConversionAdapterInterface::class);
        $this->googleAdapter->allows('platform')->andReturn(AdPlatform::Google);
        $this->googleAdapter->allows('extractUnvalidatedClickId')->andReturn(self::GCLID);
        $this->bingAdapter = Mockery::mock(AdPlatformConversionAdapterInterface::class);
        $this->bingAdapter->allows('platform')->andReturn(AdPlatform::Bing);

        $this->useCase = new ProcessLeadConversionUseCase(
            $this->submissionRepository,
            $this->actionRepository,
            new AdPlatformAdapterResolverService([$this->googleAdapter, $this->bingAdapter]),
            new ClaimedActionRunnerService($logger),
            $logger,
        );
    }

    #[Test]
    public function throws_on_a_helpscout_action_before_any_write_or_upload(): void
    {
        $this->actionRepository->expects('findActionType')->with(self::ACTION_ID)->andReturn(ActionType::HelpScout);
        $this->actionRepository->shouldNotReceive('claim');
        $this->actionRepository->shouldNotReceive('failClaim');
        $this->googleAdapter->shouldNotReceive('upload');

        try {
            $this->useCase->execute(self::SUBMISSION_ID, self::ACTION_ID, AdPlatform::Google);
            self::fail('Expected ActionTypeMismatchException');
        } catch (ActionTypeMismatchException $e) {
            self::assertSame(self::ACTION_ID, $e->actionId);
            self::assertSame(ActionType::LeadReceived, $e->expected);
            self::assertSame(ActionType::HelpScout, $e->actual);
        }
    }

    #[Test]
    public function skips_a_missing_action_without_upload(): void
    {
        $this->actionRepository->expects('findActionType')->with(self::ACTION_ID)->andReturnNull();
        $this->actionRepository->expects('claim')->with(self::ACTION_ID)->andReturnNull();
        $this->submissionRepository->shouldNotReceive('findById');
        $this->googleAdapter->shouldNotReceive('upload');

        $this->useCase->execute(self::SUBMISSION_ID, self::ACTION_ID, AdPlatform::Google);
    }

    #[Test]
    public function uploads_conversion_via_platform_adapter_and_completes_the_claim(): void
    {
        $submittedAt = new DateTimeImmutable('2026-05-16 10:30:00+00:00');
        $this->expectClaim();
        $this->expectSubmission($submittedAt);

        $capturedType = null;
        $capturedDto = null;
        $this->googleAdapter->expects('upload')
            ->andReturnUsing(static function (ConversionType $type, ConversionUploadDTO $dto) use (&$capturedType, &$capturedDto): void {
                $capturedType = $type;
                $capturedDto = $dto;
            });
        $this->bingAdapter->shouldNotReceive('upload');

        $this->actionRepository->expects('completeClaim')->with(self::ACTION_ID, self::CLAIM_TOKEN, null)->andReturn(ClaimedWrite::Written);

        $this->useCase->execute(self::SUBMISSION_ID, self::ACTION_ID, AdPlatform::Google);

        self::assertSame(ConversionType::LeadReceived, $capturedType);
        self::assertNotNull($capturedDto);
        self::assertSame(self::GCLID, $capturedDto->clickId);
        self::assertSame(self::EMAIL, $capturedDto->email);
        self::assertSame($submittedAt, $capturedDto->convertedAt);
        self::assertNull($capturedDto->value);
        self::assertNull($capturedDto->phone);
    }

    #[Test]
    public function fails_the_action_and_rethrows_a_missing_click_id(): void
    {
        $this->expectClaim();
        $this->submissionRepository->expects('findById')
            ->with(self::SUBMISSION_ID)
            ->andReturn($this->makeSubmission(new DateTimeImmutable('2026-05-16 10:30:00+00:00')));
        $this->bingAdapter->allows('extractUnvalidatedClickId')->andReturnNull();
        $this->bingAdapter->shouldNotReceive('upload');

        $this->actionRepository->expects('failClaim')->with(self::ACTION_ID, self::CLAIM_TOKEN, Mockery::type('string'))->andReturn(ClaimedWrite::Written);

        $this->expectException(InsufficientDataException::class);

        $this->useCase->execute(self::SUBMISSION_ID, self::ACTION_ID, AdPlatform::Bing);
    }

    private function expectClaim(): void
    {
        $this->actionRepository->expects('findActionType')->with(self::ACTION_ID)->andReturn(ActionType::LeadReceived);
        $this->actionRepository->expects('claim')->with(self::ACTION_ID)->andReturn(new ActionClaimDTO(
            token: self::CLAIM_TOKEN,
            attempts: 1,
            externalId: null,
            createdAt: new DateTimeImmutable('2026-05-16 10:30:00+00:00'),
        ));
    }

    private function expectSubmission(DateTimeImmutable $submittedAt): void
    {
        $this->submissionRepository->expects('findById')
            ->with(self::SUBMISSION_ID)
            ->andReturn($this->makeSubmission($submittedAt));
    }

    private function makeSubmission(DateTimeImmutable $submittedAt): ContactSubmission
    {
        return new ContactSubmission(
            form: new ContactFormData(
                name: 'Lead Customer',
                email: self::EMAIL,
                reason: ContactReason::QuotationRequest,
                message: 'Please quote for X.',
            ),
            consent: ConsentStatus::denied(),
            attribution: new MarketingAttribution(gclid: self::GCLID),
            context: new SubmissionContext(
                clientTimestamp: new DateTimeImmutable('2026-05-15 09:00:00'),
                ipAddress: '127.0.0.1',
            ),
            submittedAt: $submittedAt,
        );
    }
}
