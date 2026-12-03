<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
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
 * Store Linnworks refund and return rows, upserting each by its Linnworks row id.
 *
 * A windowed sync never deletes. A full sync deletes the stored rows absent from Linnworks' full result, per table,
 * and deletes nothing from a table whose result is empty or whose query failed.
 */
final readonly class SyncOrderRefundsAndReturnsUseCase
{
    public function __construct(
        private OrderDashboardsClientInterface $dashboardsClient,
        private OrderRefundRepositoryInterface $refundRepository,
        private OrderReturnRepositoryInterface $returnRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * Upsert the refund rows created or actioned, and the return rows last changed, in [from, to).
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function syncWindow(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        $this->logger->info('Starting Linnworks refund and return window sync', [
            'from' => $from->format(\DATE_ATOM),
            'to' => $to->format(\DATE_ATOM),
        ]);

        $refunds = $this->dashboardsClient->getRefunds($from, $to);
        $this->refundRepository->upsertAll($refunds);

        $returns = $this->dashboardsClient->getReturns($from, $to);
        $this->returnRepository->upsertAll($returns);

        $this->logger->info('Linnworks refund and return window sync completed', [
            'refunds' => \count($refunds),
            'returns' => \count($returns),
        ]);
    }

    /**
     * Upsert every refund and return row, then delete the stored rows Linnworks no longer holds.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function syncAll(): void
    {
        $this->logger->info('Starting Linnworks refund and return full sync');

        [$refunds, $refundsDeleted] = $this->syncAllRefunds();
        [$returns, $returnsDeleted] = $this->syncAllReturns();

        $this->logger->info('Linnworks refund and return full sync completed', [
            'refunds' => $refunds,
            'refunds_deleted' => $refundsDeleted,
            'returns' => $returns,
            'returns_deleted' => $returnsDeleted,
        ]);
    }

    /**
     * @return array{int, int} rows stored and rows deleted
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncAllRefunds(): array
    {
        $refunds = $this->dashboardsClient->getRefunds();

        if ($refunds === []) {
            $this->logger->warning('Linnworks full refund sync returned no rows; nothing deleted');

            return [0, 0];
        }

        $this->refundRepository->upsertAll($refunds);
        $keep = \array_map(static fn(LinnworksOrderRefundDTO $refund): string => $refund->refundRowId->value, $refunds);

        return [\count($refunds), $this->refundRepository->deleteAllExcept($keep)];
    }

    /**
     * @return array{int, int} rows stored and rows deleted
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncAllReturns(): array
    {
        $returns = $this->dashboardsClient->getReturns();

        if ($returns === []) {
            $this->logger->warning('Linnworks full return sync returned no rows; nothing deleted');

            return [0, 0];
        }

        $this->returnRepository->upsertAll($returns);
        $keep = \array_map(static fn(LinnworksOrderReturnDTO $return): int => $return->returnId, $returns);

        return [\count($returns), $this->returnRepository->deleteAllExcept($keep)];
    }
}
