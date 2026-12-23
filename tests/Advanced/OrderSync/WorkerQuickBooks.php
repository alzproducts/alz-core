<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerMatchDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerResolutionDTO;
use App\Application\QuickBooks\OrderSync\DTOs\PostableDocumentDTO;
use App\Application\QuickBooks\OrderSync\Results\BatchItemOutcomeResult;
use App\Application\QuickBooks\OrderSync\Results\CustomerResolutionResult;
use App\Application\QuickBooks\OrderSync\Results\DocumentLookupResult;
use App\Application\QuickBooks\OrderSync\Results\ItemLookupResult;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\QuickBooks\Enums\QuickBooksFaultKind;
use App\Domain\QuickBooks\Exceptions\QuickBooksDeadlineExceededException;
use App\Domain\QuickBooks\Exceptions\QuickBooksFaultException;
use App\Domain\QuickBooks\ValueObjects\QuickBooksFault;
use App\Domain\Shared\ValueObjects\Deadline;
use Closure;
use Override;
use SensitiveParameter;
use Throwable;

/**
 * QuickBooks as one run sees it: each call can fail, and other steps can happen while it is under way.
 */
final readonly class WorkerQuickBooks implements QuickBooksOrderPostingInterface
{
    private const string SERVICE = 'QuickBooks';

    public function __construct(
        private SimulatedWorker $worker,
        private InMemoryQuickBooks $quickBooks,
        private SimulatedClock $clock,
    ) {}

    #[Override]
    public function findItems(#[SensitiveParameter] ApiKeyToken $accessToken, array $skus, Deadline $deadline): ItemLookupResult
    {
        return $this->read($deadline, fn(): ItemLookupResult => $this->quickBooks->findItems($skus));
    }

    #[Override]
    public function findDocuments(#[SensitiveParameter] ApiKeyToken $accessToken, array $docNumbers, Deadline $deadline): DocumentLookupResult
    {
        return $this->read($deadline, fn(): DocumentLookupResult => $this->quickBooks->findDocuments($docNumbers));
    }

    #[Override]
    public function findOrCreateCustomers(#[SensitiveParameter] ApiKeyToken $accessToken, array $customers, Deadline $deadline): CustomerResolutionResult
    {
        return $this->read($deadline, static fn(): CustomerResolutionResult => CustomerResolutionResult::of(\array_map(
            static fn(CustomerDraftDTO $customer): CustomerResolutionDTO => CustomerResolutionDTO::matched(
                $customer->displayName,
                new CustomerMatchDTO('customer-1', $customer->displayName, null, 'GBP'),
            ),
            $customers,
        )));
    }

    #[Override]
    public function createDocuments(#[SensitiveParameter] ApiKeyToken $accessToken, array $documents, Deadline $deadline): array
    {
        $failure = $this->startCall($deadline);
        if ($failure?->stopsBeforeSending() === true) {
            throw $this->thrown($failure);
        }

        $posts = \array_map(fn(PostableDocumentDTO $document): DocumentPost => $this->post($document, $failure), $documents);
        $this->worker->interruptibleMoment();
        foreach ($posts as $post) {
            if ($post->sent !== null && $post->failure?->landsLate() !== true) {
                $this->quickBooks->land($post->sent);
            }
        }

        if ($failure?->breaksOffAfterSending() === true) {
            throw $this->thrown($failure);
        }

        return \array_map(self::outcome(...), $posts);
    }

    private function post(PostableDocumentDTO $document, ?WorkerFailure $failure): DocumentPost
    {
        $affected = \array_map(static fn(int $reference): string => "A{$reference}", $this->worker->step->affected);
        $own = \in_array($document->draft->core->docNumber, $affected, true) ? $failure : null;
        $arrives = $own !== WorkerFailure::Refused && $own !== WorkerFailure::CallLost;

        return new DocumentPost($own, $arrives ? $this->quickBooks->send($document) : null);
    }

    private static function outcome(DocumentPost $post): BatchItemOutcomeResult
    {
        return match (true) {
            $post->failure === WorkerFailure::Refused => BatchItemOutcomeResult::faulted(new QuickBooksFault(QuickBooksFaultKind::Validation)),
            $post->failure !== null || $post->sent === null => BatchItemOutcomeResult::ambiguous(),
            default => BatchItemOutcomeResult::created($post->sent->document->qboId),
        };
    }

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $answer
     *
     * @param Closure(): T $answer
     *
     * @return T
     */
    private function read(Deadline $deadline, Closure $answer): mixed
    {
        $failure = $this->startCall($deadline);
        $result = $answer();
        $this->worker->interruptibleMoment();

        return $failure === null ? $result : throw $this->thrown($failure);
    }

    private function startCall(Deadline $deadline): ?WorkerFailure
    {
        $failure = $this->worker->startCall();
        $this->worker->interruptibleMoment();
        $secondsLeft = $deadline->secondsLeft($this->clock->now()) - InMemoryQuickBooks::CALL_SECONDS;

        return $secondsLeft < 0 ? throw new QuickBooksDeadlineExceededException($secondsLeft) : $failure;
    }

    private function thrown(WorkerFailure $failure): Throwable
    {
        return match (true) {
            $failure->killsWorker() => $this->worker->die(),
            $failure === WorkerFailure::TokenRejected => new AuthenticationExpiredException(self::SERVICE),
            $failure === WorkerFailure::Refused => new QuickBooksFaultException(self::SERVICE, new QuickBooksFault(QuickBooksFaultKind::Validation)),
            $failure === WorkerFailure::ReplyUnreadable, $failure === WorkerFailure::ThrowsAndLandsLate => new UnexpectedApiResultException(self::SERVICE, $failure->value),
            default => new ExternalServiceUnavailableException(self::SERVICE),
        };
    }
}
