<?php

declare(strict_types=1);

namespace Tests\Unit\Application\ContactSubmission\Services;

use App\Application\ContactSubmission\Services\ContactSubmissionFailureAlertService;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\EmailValidationServiceInterface;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\Events\ContactFormProcessingFailedEvent;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Event;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ContactSubmissionFailureAlertService::class)]
final class ContactSubmissionFailureAlertServiceTest extends TestCase
{
    private const string SUBMISSION_ID = 'submission-uuid-123';

    private const string MESSAGE = 'API request validation failed';

    private ContactSubmissionRepositoryInterface&MockInterface $submissionRepository;

    private EmailValidationServiceInterface&MockInterface $emailValidator;

    private LoggerInterface&MockInterface $logger;

    private ContactSubmissionFailureAlertService $alert;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ContactFormProcessingFailedEvent::class]);

        $this->submissionRepository = Mockery::mock(ContactSubmissionRepositoryInterface::class);
        $this->emailValidator = Mockery::mock(EmailValidationServiceInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->alert = new ContactSubmissionFailureAlertService(
            submissionRepository: $this->submissionRepository,
            emailValidator: $this->emailValidator,
            logger: $this->logger,
            eventDispatcher: \app(Dispatcher::class),
        );
    }

    #[Test]
    public function it_fires_the_failure_event_with_the_cause_and_email_validity(): void
    {
        $this->submissionRepository->expects('findById')->with(self::SUBMISSION_ID)->andReturn($this->submission());
        $this->emailValidator->expects('looksDeliverable')->with('test@example.com')->andReturn(false);

        $this->alert->send(self::SUBMISSION_ID, self::MESSAGE);

        Event::assertDispatched(
            ContactFormProcessingFailedEvent::class,
            static fn(ContactFormProcessingFailedEvent $event): bool => $event->submissionId === self::SUBMISSION_ID
                && $event->exceptionMessage === self::MESSAGE
                && $event->emailValid === false,
        );
    }

    #[Test]
    public function it_fires_the_event_with_unknown_email_validity_when_the_lookup_fails(): void
    {
        $this->submissionRepository->expects('findById')
            ->andThrow(new ExternalServiceUnavailableException('Database'));

        $this->alert->send(self::SUBMISSION_ID, self::MESSAGE);

        Event::assertDispatched(
            ContactFormProcessingFailedEvent::class,
            static fn(ContactFormProcessingFailedEvent $event): bool => $event->emailValid === null,
        );
    }

    private function submission(): ContactSubmission
    {
        return new ContactSubmission(
            form: new ContactFormData(
                name: 'Test User',
                email: 'test@example.com',
                reason: ContactReason::Other,
                message: 'Test message',
            ),
            consent: ConsentStatus::denied(),
            attribution: MarketingAttribution::empty(),
            context: new SubmissionContext(
                clientTimestamp: new DateTimeImmutable('2024-01-15 10:00:00'),
                ipAddress: '127.0.0.1',
            ),
        );
    }
}
