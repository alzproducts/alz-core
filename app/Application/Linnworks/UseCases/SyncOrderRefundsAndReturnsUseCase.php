<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Store the Linnworks refunds and returns actioned in [from, to), upserting each by its Linnworks row id.
 */
final readonly class SyncOrderRefundsAndReturnsUseCase
{
    // intentional: one dashboard script returns its whole result unpaged, so a years-long backfill is read a slice at a time.
    private const string CHUNK = '+30 days';

    public function __construct(
        private OrderDashboardsClientInterface $dashboardsClient,
        private OrderRefundRepositoryInterface $refundRepository,
        private OrderReturnRepositoryInterface $returnRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        $this->logger->info('Starting Linnworks refund and return sync', [
            'from' => $from->format(\DATE_ATOM),
            'to' => $to->format(\DATE_ATOM),
        ]);

        $refunds = 0;
        $returns = 0;

        for ($start = $from; $start < $to; $start = $end) {
            $end = \min($start->modify(self::CHUNK), $to);
            [$chunkRefunds, $chunkReturns] = $this->syncWindow($start, $end);
            $refunds += $chunkRefunds;
            $returns += $chunkReturns;
        }

        $this->logger->info('Linnworks refund and return sync completed', ['refunds' => $refunds, 'returns' => $returns]);
    }

    /**
     * @return array{int, int} refunds and returns stored
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncWindow(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $refunds = $this->dashboardsClient->getActionedRefunds($start, $end);
        $this->refundRepository->upsertAll($refunds);

        $returns = $this->dashboardsClient->getActionedReturns($start, $end);
        $this->returnRepository->upsertAll($returns);

        return [\count($refunds), \count($returns)];
    }
}
