<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use App\Application\ClaimedActions\Services\ClaimedActionRunnerService;
use App\Application\ContactSubmission\Resolvers\ExistingConversationResolver;
use App\Application\ContactSubmission\Services\ContactSubmissionFailureAlertService;
use App\Application\ContactSubmission\Services\EmailValidationNoteService;
use App\Application\ContactSubmission\Transformers\ContactSubmissionToConversationCommandTransformer;
use App\Application\ContactSubmission\UseCases\ProcessContactSubmissionUseCase;
use App\Application\Contracts\EmailValidationServiceInterface;
use App\Application\HelpScout\Config\HelpScoutSystemUserId;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\Events\ContactFormProcessingFailedEvent;
use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\IntId;
use Illuminate\Events\Dispatcher;
use OutOfRangeException;
use Override;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Forms one customer sent with the same reason, taken through every delivery of their jobs by the real use cases.
 */
final class ContactFormHistory
{
    private const int LEASE_SECONDS = 360;

    private const int MAILBOX_ID = 1;

    public readonly InMemoryHelpScout $helpScout;

    private readonly SimulatedClock $clock;

    private readonly FaultSwitch $faults;

    private readonly InMemoryContactActions $actions;

    private readonly ProcessContactSubmissionUseCase $useCase;

    /**
     * @var list<array{submissionId: string, actionId: string}>
     */
    private array $forms = [];

    /**
     * @var list<string>
     */
    private array $reportedFailures = [];

    /**
     * @param list<string> $messages one form each
     */
    public function __construct(string $email, array $messages)
    {
        $this->clock = new SimulatedClock();
        $this->faults = new FaultSwitch();
        $this->helpScout = new InMemoryHelpScout($this->clock, $this->faults);
        $this->actions = new InMemoryContactActions($this->clock, $this->faults);

        $submissions = new InMemoryContactSubmissions();
        $this->useCase = $this->useCase($submissions);

        foreach ($messages as $message) {
            $submissionId = $submissions->save(self::submission($email, $message));
            $this->forms[] = [
                'submissionId' => $submissionId,
                'actionId' => $this->actions->create($submissionId, ActionType::HelpScout),
            ];
        }
    }

    public function deliver(int $form, Fault $fault): void
    {
        ['submissionId' => $submissionId, 'actionId' => $actionId] = $this->form($form);

        if ($fault !== Fault::DeliveredBeforeDue) {
            $this->waitUntilDue($actionId);
        }

        $this->faults->set($fault);
        try {
            $this->useCase->execute($submissionId, $actionId);
        } catch (Throwable $stopped) {
            if (! $stopped instanceof ExternalServiceUnavailableException && ! $stopped instanceof WorkerDiedError) {
                throw $stopped;
            }
        } finally {
            $this->faults->set(Fault::None);
        }
    }

    public function finishWithHealthyDeliveries(): void
    {
        foreach (\array_keys($this->forms) as $form) {
            // intentional: one past the limit, for a worker that died on the last attempt.
            for ($delivery = 0; $delivery <= ActionAttempts::LIMIT; $delivery++) {
                $this->deliver($form, Fault::None);
            }
        }
    }

    public function isSettled(int $form): bool
    {
        return $this->isCompleted($form) || $this->row($form)->status() === ActionStatus::Failed;
    }

    public function isCompleted(int $form): bool
    {
        return $this->row($form)->status() === ActionStatus::Completed;
    }

    public function linkedTicketText(int $form): ?string
    {
        $ticketId = $this->row($form)->externalId();

        return $ticketId === null ? null : $this->helpScout->ticketText($ticketId);
    }

    public function failureWasReported(int $form): bool
    {
        return \in_array($this->form($form)['submissionId'], $this->reportedFailures, true);
    }

    /**
     * @return array{submissionId: string, actionId: string}
     */
    private function form(int $form): array
    {
        return $this->forms[$form] ?? throw new OutOfRangeException("No form {$form}");
    }

    private function row(int $form): ContactActionRow
    {
        return $this->actions->row($this->form($form)['actionId']);
    }

    private function waitUntilDue(string $actionId): void
    {
        $row = $this->actions->row($actionId);

        if ($row->status() === ActionStatus::Processing) {
            $this->clock->advance(self::LEASE_SECONDS + 1);
            $this->actions->releaseExpiredLease($actionId, SimulatedClock::dateAt($this->clock->now() - self::LEASE_SECONDS));
        }

        $this->clock->advanceTo($row->dueAt());
    }

    private function useCase(InMemoryContactSubmissions $submissions): ProcessContactSubmissionUseCase
    {
        $logger = new NullLogger();
        $emailValidator = self::deliverableEmails();
        $events = new Dispatcher();
        $events->listen(ContactFormProcessingFailedEvent::class, function (ContactFormProcessingFailedEvent $event): void {
            $this->reportedFailures[] = $event->submissionId;
        });

        return new ProcessContactSubmissionUseCase(
            submissionRepository: $submissions,
            actionRepository: $this->actions,
            helpScoutClient: $this->helpScout,
            transformer: new ContactSubmissionToConversationCommandTransformer(),
            emailValidationNote: new EmailValidationNoteService($this->helpScout, $emailValidator, new HelpScoutSystemUserId(IntId::from(1)), $logger),
            logger: $logger,
            eventDispatcher: $events,
            runner: new ClaimedActionRunnerService($logger),
            failureAlert: new ContactSubmissionFailureAlertService($submissions, $emailValidator, $logger, $events),
            existingConversation: new ExistingConversationResolver($this->helpScout, $logger, self::MAILBOX_ID),
        );
    }

    private static function deliverableEmails(): EmailValidationServiceInterface
    {
        return new class implements EmailValidationServiceInterface {
            #[Override]
            public function looksDeliverable(string $email): bool
            {
                return true;
            }
        };
    }

    private static function submission(string $email, string $message): ContactSubmission
    {
        return new ContactSubmission(
            form: new ContactFormData(name: 'Jane Doe', email: $email, reason: ContactReason::Other, message: $message),
            consent: ConsentStatus::denied(),
            attribution: MarketingAttribution::empty(),
            context: new SubmissionContext(clientTimestamp: SimulatedClock::dateAt(1_800_000_000), ipAddress: '127.0.0.1'),
        );
    }
}
