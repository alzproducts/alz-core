<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Contracts\ErrorReporterInterface;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class HandleCallLeadConversionFailureUseCase
{
    public function __construct(
        private CallTrackingActionRepositoryInterface $actionRepository,
        private ErrorReporterInterface $errorReporter,
        private LoggerInterface $logger,
    ) {}

    public function execute(string $visitId, string $actionId, string $exceptionMessage, int $attempts): void
    {
        $this->logger->info('Handling call lead conversion failure', [
            'visit_id' => $visitId,
            'action_id' => $actionId,
            'attempts' => $attempts,
        ]);

        $this->logger->error('Call lead conversion permanently failed', [
            'visit_id' => $visitId,
            'action_id' => $actionId,
            'exception' => $exceptionMessage,
            'attempts' => $attempts,
        ]);

        $this->markActionFailed($visitId, $actionId, $exceptionMessage, $attempts);
    }

    private function markActionFailed(string $visitId, string $actionId, string $exceptionMessage, int $attempts): void
    {
        try {
            $this->actionRepository->markFailed(
                $actionId,
                "Retries exhausted after {$attempts} attempts: {$exceptionMessage}",
            );
        } catch (Throwable $e) {
            $context = [
                'visit_id' => $visitId,
                'action_id' => $actionId,
                'attempts' => $attempts,
                'original_exception' => $exceptionMessage,
                'mark_failed_exception' => $e::class,
                'mark_failed_message' => $e->getMessage(),
            ];
            $this->logger->critical('Failed to mark call lead conversion action as failed after exhaustion', $context);
            $this->errorReporter->report($e, $context);
        }
    }
}
