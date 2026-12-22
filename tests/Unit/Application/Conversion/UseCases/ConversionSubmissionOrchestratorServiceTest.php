<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingCallRepositoryInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Application\Conversion\CallTracking\UseCases\SubmitCallLeadConversionUseCase;
use App\Application\Conversion\UseCases\ConversionSubmissionOrchestratorService;
use App\Application\Conversion\UseCases\SubmitLeadConversionUseCase;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\CallTracking\Enums\CallStatus;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingCall;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\ValueObjects\IpAddress;
use App\Domain\ValueObjects\Uuid;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ConversionSubmissionOrchestratorService::class)]
#[Group('bypass-finals')]
final class ConversionSubmissionOrchestratorServiceTest extends TestCase
{
    private const string ID = '11111111-1111-4111-8111-111111111111';

    private const string CALLER_PHONE = '+447911123456';

    private ContactSubmissionRepositoryInterface&MockInterface $submissions;

    private CallTrackingCallRepositoryInterface&MockInterface $calls;

    private CallTrackingVisitRepositoryInterface&MockInterface $visits;

    private SubmitLeadConversionUseCase&MockInterface $formUseCase;

    private SubmitCallLeadConversionUseCase&MockInterface $callUseCase;

    private ConversionSubmissionOrchestratorService $service;

    private Uuid $id;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->submissions = Mockery::mock(ContactSubmissionRepositoryInterface::class);
        $this->calls = Mockery::mock(CallTrackingCallRepositoryInterface::class);
        $this->visits = Mockery::mock(CallTrackingVisitRepositoryInterface::class);
        $this->formUseCase = Mockery::mock(SubmitLeadConversionUseCase::class);
        $this->callUseCase = Mockery::mock(SubmitCallLeadConversionUseCase::class);
        $this->id = new Uuid(self::ID);

        $this->service = new ConversionSubmissionOrchestratorService(
            $this->submissions,
            $this->calls,
            $this->visits,
            $this->formUseCase,
            $this->callUseCase,
            Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
        );
    }

    #[Test]
    public function routes_a_form_submission_id_to_the_form_pipeline_only(): void
    {
        $this->submissions->expects('existsById')->with(self::ID)->andReturnTrue();
        $this->formUseCase->expects('execute')->with($this->id, true);
        $this->calls->shouldNotReceive('findById');
        $this->callUseCase->shouldNotReceive('execute');

        $this->service->execute($this->id, true);
    }

    #[Test]
    public function routes_an_id_without_a_form_submission_to_the_call_pipeline(): void
    {
        $visit = self::visit();
        $this->submissions->expects('existsById')->with(self::ID)->andReturnFalse();
        $this->calls->expects('findById')->with($this->id)->andReturn(self::storedCall());
        $this->visits->expects('findByCallId')->with($this->id)->andReturn($visit);
        $this->callUseCase->expects('execute')->with(
            $visit,
            $this->id,
            Mockery::on(static fn(PhoneNumberE164 $phone): bool => $phone->value === self::CALLER_PHONE),
            false,
        );
        $this->formUseCase->shouldNotReceive('execute');

        $this->service->execute($this->id, false);
    }

    #[Test]
    public function an_id_matching_neither_a_form_nor_a_call_is_reported_as_a_missing_conversion(): void
    {
        $missingCall = new RecordNotFoundException('CallTrackingCall', self::ID);
        $this->submissions->expects('existsById')->andReturnFalse();
        $this->calls->expects('findById')->andThrow($missingCall);
        $this->visits->shouldNotReceive('findByCallId');
        $this->callUseCase->shouldNotReceive('execute');

        try {
            $this->service->execute($this->id, true);
            self::fail('Expected RecordNotFoundException');
        } catch (RecordNotFoundException $e) {
            self::assertSame('Conversion', $e->resourceType);
            self::assertSame(self::ID, $e->resourceId);
            self::assertSame($missingCall, $e->getPrevious());
        }
    }

    #[Test]
    public function a_failing_form_submission_never_falls_back_to_the_call_pipeline(): void
    {
        $failure = new InsufficientDataException('ContactSubmission', 'a gclid or msclkid for conversion tracking');
        $this->submissions->expects('existsById')->andReturnTrue();
        $this->formUseCase->expects('execute')->andThrow($failure);
        $this->calls->shouldNotReceive('findById');
        $this->callUseCase->shouldNotReceive('execute');

        $this->expectExceptionObject($failure);

        $this->service->execute($this->id, true);
    }

    private static function storedCall(): CallTrackingCall
    {
        return new CallTrackingCall(
            callSid: 'CA00000000000000000000000000000001',
            trackingNumberDialled: '+441234567890',
            callerPhoneNumber: self::CALLER_PHONE,
            callStatus: CallStatus::Initiated,
            id: new Uuid(self::ID),
        );
    }

    private static function visit(): CallTrackingVisit
    {
        return new CallTrackingVisit(
            attribution: new MarketingAttribution(gclid: 'CjwKCAjwTestGclid12345'),
            marketingConsentGranted: true,
            trackingNumberShown: PhoneNumberE164::from('+441234567890'),
            ipAddress: IpAddress::from('127.0.0.1'),
            userAgent: null,
        );
    }
}
