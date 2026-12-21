<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Enums\ClaimedWrite;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class HandleCallLeadConversionFailureUseCase
{
    public function __construct(
        private CallTrackingActionRepositoryInterface $actionRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(string $visitId, string $actionId, string $claimToken, string $message): ClaimedWrite
    {
        $this->logger->info('Failing call lead conversion action', [
            'visit_id' => $visitId,
            'action_id' => $actionId,
        ]);

        $context = ['visit_id' => $visitId, 'action_id' => $actionId];

        if ($this->actionRepository->failClaim($actionId, $claimToken, $message) === ClaimedWrite::ClaimLost) {
            $this->logger->warning('Call lead conversion action claim lost — failure not recorded', $context);

            return ClaimedWrite::ClaimLost;
        }

        $this->logger->error('Call lead conversion permanently failed', [...$context, 'exception' => $message]);

        return ClaimedWrite::Written;
    }
}
