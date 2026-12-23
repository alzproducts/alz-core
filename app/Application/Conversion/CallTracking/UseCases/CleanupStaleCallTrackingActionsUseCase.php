<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\ClaimedActions\Services\StaleActionSweeperService;
use App\Application\Contracts\Conversion\CallTracking\CallConversionDispatcherInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\CallTracking\Commands\CallLeadConversionCommand;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

final readonly class CleanupStaleCallTrackingActionsUseCase
{
    public function __construct(
        private StaleActionSweeperService $sweeper,
        private CallTrackingActionRepositoryInterface $repository,
        private CallConversionDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): void
    {
        $this->logger->info('Sweeping stale call tracking actions');

        $this->sweeper->sweep($this->repository, 'call tracking action', $this->dispatch(...));
    }

    private function dispatch(RecoverableCallActionDTO $action): ?string
    {
        try {
            $command = self::buildCommand($action);
        } catch (InsufficientDataException|InvalidFormatException) {
            return 'Call action has no linked call with a valid caller phone';
        }

        $this->dispatcher->dispatchCallLeadConversion($command);

        return null;
    }

    /**
     * @throws InsufficientDataException
     * @throws InvalidFormatException
     */
    private static function buildCommand(RecoverableCallActionDTO $action): CallLeadConversionCommand
    {
        if ($action->callerPhone === null) {
            throw new InsufficientDataException('CallTrackingAction', 'a linked call to read the caller phone from');
        }

        return new CallLeadConversionCommand(
            new Uuid($action->visitId),
            new Uuid($action->actionId),
            PhoneNumberE164::from($action->callerPhone),
            $action->platform,
        );
    }
}
