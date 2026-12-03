<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRefundHeaderRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;

/**
 * Store Linnworks refund header, refund and return rows, upserting each by its Linnworks row id.
 *
 * A windowed sync never deletes. A full sync deletes the stored rows absent from Linnworks' full result, per table,
 * and deletes nothing from a table whose result is empty or whose query failed.
 */
final readonly class SyncOrderRefundsAndReturnsUseCase
{
    public function __construct(
        private OrderDashboardsClientInterface $dashboardsClient,
        private OrderRefundHeaderRepositoryInterface $headerRepository,
        private OrderRefundRepositoryInterface $refundRepository,
        private OrderReturnRepositoryInterface $returnRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * Sync the given window, or every row when none is given.
     *
     * A window upserts the header and refund rows created or actioned, and the return rows last changed, in [from, to).
     * No window upserts every row, then deletes the stored rows Linnworks no longer holds.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function sync(?DateRange $window = null): void
    {
        if ($window === null) {
            $this->syncAll();

            return;
        }

        $this->syncWindow($window);
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncWindow(DateRange $window): void
    {
        $this->logger->info('Starting Linnworks refund and return window sync', [
            'from' => $window->from->format(\DATE_ATOM),
            'to' => $window->to->format(\DATE_ATOM),
        ]);

        [$headers, $refunds, $returns] = $this->upsertWindow($window);

        $this->logger->info('Linnworks refund and return window sync completed', [
            'refund_headers' => $headers,
            'refunds' => $refunds,
            'returns' => $returns,
        ]);
    }

    /**
     * @return array{int, int, int} refund header, refund and return rows stored
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function upsertWindow(DateRange $window): array
    {
        $headers = $this->dashboardsClient->getRefundHeaders($window->from, $window->to);
        $this->headerRepository->upsertAll($headers);

        $refunds = $this->dashboardsClient->getRefunds($window->from, $window->to);
        $this->refundRepository->upsertAll($refunds);

        $returns = $this->dashboardsClient->getReturns($window->from, $window->to);
        $this->returnRepository->upsertAll($returns);

        return [\count($headers), \count($refunds), \count($returns)];
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncAll(): void
    {
        $this->logger->info('Starting Linnworks refund and return full sync');

        [$headers, $headersDeleted] = $this->syncAllHeaders();
        [$refunds, $refundsDeleted] = $this->syncAllRefunds();
        [$returns, $returnsDeleted] = $this->syncAllReturns();

        $this->logger->info('Linnworks refund and return full sync completed', [
            'refund_headers' => $headers,
            'refund_headers_deleted' => $headersDeleted,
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
    private function syncAllHeaders(): array
    {
        $headers = $this->dashboardsClient->getRefundHeaders();

        if ($headers === []) {
            $this->logger->warning('Linnworks full refund header sync returned no rows; nothing deleted');

            return [0, 0];
        }

        $this->headerRepository->upsertAll($headers);
        $keep = \array_map(static fn(LinnworksOrderRefundHeaderDTO $header): int => $header->pkRefundHeaderId, $headers);

        return [\count($headers), $this->headerRepository->deleteAllExcept($keep)];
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
        $keep = \array_map(static fn(LinnworksOrderRefundDTO $refund): string => $refund->pkRefundRowId, $refunds);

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
        $keep = \array_map(static fn(LinnworksOrderReturnDTO $return): int => $return->pkReturnId, $returns);

        return [\count($returns), $this->returnRepository->deleteAllExcept($keep)];
    }
}
