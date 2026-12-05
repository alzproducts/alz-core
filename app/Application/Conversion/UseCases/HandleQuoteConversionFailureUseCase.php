<?php

declare(strict_types=1);

namespace App\Application\Conversion\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class HandleQuoteConversionFailureUseCase
{
    public function __construct(
        private ContactSubmissionActionRepositoryInterface $actionRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(string $submissionId, string $actionId, string $claimToken, string $message): bool
    {
        $context = ['submission_id' => $submissionId, 'action_id' => $actionId];

        $this->logger->info('Failing quote conversion action', $context);

        if (! $this->actionRepository->failClaim($actionId, $claimToken, $message)) {
            $this->logger->warning('Quote conversion action claim lost — failure not recorded', $context);

            return false;
        }

        $this->logger->error('Quote conversion permanently failed', [...$context, 'exception' => $message]);

        return true;
    }
}
