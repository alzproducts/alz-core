<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\UseCases;

use App\Application\ClaimedActions\Services\StaleActionSweeperService;
use App\Application\ContactSubmission\DTOs\RecoverableActionDTO;
use App\Application\Contracts\ContactSubmission\ContactFormDispatcherInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\Conversion\ConversionDispatcherInterface;
use App\Application\Conversion\Commands\LeadConversionCommand;
use App\Application\Conversion\Commands\QuoteConversionCommand;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

final readonly class CleanupStaleContactActionsUseCase
{
    public function __construct(
        private StaleActionSweeperService $sweeper,
        private ContactSubmissionActionRepositoryInterface $repository,
        private ContactFormDispatcherInterface $contactFormDispatcher,
        private ConversionDispatcherInterface $conversionDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): void
    {
        $this->logger->info('Sweeping stale contact submission actions');

        $this->sweeper->sweep($this->repository, 'contact action', $this->dispatch(...));
    }

    private function dispatch(RecoverableActionDTO $action): ?string
    {
        return match ($action->actionType) {
            ActionType::HelpScout => $this->dispatchHelpScout($action),
            ActionType::LeadReceived => $this->dispatchLeadConversion($action),
            ActionType::QuoteIssued => $this->dispatchQuoteConversion($action),
        };
    }

    private function dispatchHelpScout(RecoverableActionDTO $action): null
    {
        $this->contactFormDispatcher->dispatchContactSubmissionProcessing($action->submissionId, $action->actionId);

        return null;
    }

    private function dispatchLeadConversion(RecoverableActionDTO $action): ?string
    {
        if ($action->adPlatform === null) {
            return 'Conversion action has no ad platform';
        }

        $this->conversionDispatcher->dispatchLeadConversion(new LeadConversionCommand(
            new Uuid($action->submissionId),
            new Uuid($action->actionId),
            $action->adPlatform,
        ));

        return null;
    }

    private function dispatchQuoteConversion(RecoverableActionDTO $action): ?string
    {
        if ($action->adPlatform === null || $action->quoteValue === null || $action->quoteConvertedAt === null) {
            return 'Quote action has no stored ad platform, value or converted-at';
        }

        $this->conversionDispatcher->dispatchQuoteConversion(new QuoteConversionCommand(
            submissionId: new Uuid($action->submissionId),
            actionId: new Uuid($action->actionId),
            value: $action->quoteValue,
            convertedAt: $action->quoteConvertedAt,
            platform: $action->adPlatform,
        ));

        return null;
    }
}
