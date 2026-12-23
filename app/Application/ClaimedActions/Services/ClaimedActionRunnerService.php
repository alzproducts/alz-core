<?php

declare(strict_types=1);

namespace App\Application\ClaimedActions\Services;

use App\Application\ClaimedActions\DTOs\FinishedWorkDTO;
use App\Application\ClaimedActions\Params\ClaimedActionParams;
use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Closure;
use Psr\Log\LoggerInterface;

/**
 * Runs one claimed action to its next state: completed, failed, or pending again after a delay.
 *
 * Any exception it does not expect leaves the claim in place, so the stale action sweep recovers the action.
 */
final readonly class ClaimedActionRunnerService
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    /**
     * @param Closure(ActionClaimDTO): FinishedWorkDTO $work
     *
     * @throws ExternalServiceUnavailableException Carries the delay when the action went back to pending
     * @throws PermanentApiFailure
     * @throws AbstractDataException
     * @throws UnsupportedConversionTypeException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function run(ClaimedActionParams $action, Closure $work): void
    {
        $claim = $this->claimWithinLimit($action);
        if ($claim === null) {
            return;
        }

        try {
            $finished = $work($claim);
        } catch (TransientApiFailure|PermanentApiFailure|AbstractDataException|UnsupportedConversionTypeException $e) {
            $this->settleFailure($action, $claim, $e);

            return;
        }

        $this->complete($action, $claim, $finished);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function claimWithinLimit(ClaimedActionParams $action): ?ActionClaimDTO
    {
        $claim = $action->repository->claim($action->actionId);

        if ($claim === null) {
            $this->logger->info("{$action->label} action missing or not claimable — skipping", $action->logContext);

            return null;
        }

        if (new ActionAttempts($claim->attempts)->isPastLimit()) {
            $this->fail($action, $claim, 'Attempt limit exceeded');

            return null;
        }

        return $claim;
    }

    /**
     * @throws PermanentApiFailure
     * @throws AbstractDataException
     * @throws UnsupportedConversionTypeException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function settleFailure(
        ClaimedActionParams $action,
        ActionClaimDTO $claim,
        TransientApiFailure|PermanentApiFailure|AbstractDataException|UnsupportedConversionTypeException $e,
    ): void {
        if ($e instanceof TransientApiFailure) {
            $this->retryOrFail($action, $claim, $e);

            return;
        }

        if ($this->fail($action, $claim, $e->getMessage())) {
            throw $e;
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function retryOrFail(ClaimedActionParams $action, ActionClaimDTO $claim, TransientApiFailure $e): void
    {
        $attempts = new ActionAttempts($claim->attempts);

        if ($attempts->isLast()) {
            $this->fail($action, $claim, $e->getMessage(), 'Retries exhausted: ');

            return;
        }

        $delay = $attempts->retryDelay($e->retryAfter);
        if ($this->held($action->repository->returnToPending($action->actionId, $claim->token, $delay), $action)) {
            throw new ExternalServiceUnavailableException($e->serviceName, $delay, $e);
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function fail(ClaimedActionParams $action, ActionClaimDTO $claim, string $cause, string $storedPrefix = ''): bool
    {
        $message = $storedPrefix . $cause;

        if (! $this->held($action->repository->failClaim($action->actionId, $claim->token, $message), $action)) {
            return false;
        }

        $this->logger->error("{$action->label} permanently failed", [...$action->logContext, 'exception' => $message]);

        if ($action->onFailed !== null) {
            ($action->onFailed)($cause);
        }

        return true;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function complete(ClaimedActionParams $action, ActionClaimDTO $claim, FinishedWorkDTO $finished): void
    {
        if (! $this->held($action->repository->completeClaim($action->actionId, $claim->token, $finished->externalId), $action)) {
            return;
        }

        if ($finished->onCompleted !== null) {
            ($finished->onCompleted)();
        }

        $this->logger->info("{$action->label} completed", [...$action->logContext, 'external_id' => $finished->externalId]);
    }

    private function held(ClaimedWrite $write, ClaimedActionParams $action): bool
    {
        if ($write === ClaimedWrite::ClaimLost) {
            $this->logger->warning("{$action->label} action claim lost — write skipped", $action->logContext);
        }

        return $write === ClaimedWrite::Written;
    }
}
