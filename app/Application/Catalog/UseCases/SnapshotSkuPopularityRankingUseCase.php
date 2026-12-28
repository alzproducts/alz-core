<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\SkuPopularityRankingSnapshotRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Psr\Log\LoggerInterface;

final readonly class SnapshotSkuPopularityRankingUseCase
{
    public function __construct(
        private SkuPopularityRankingSnapshotRepositoryInterface $snapshotRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(): void
    {
        $this->logger->info('SnapshotSkuPopularityRanking: starting');

        $rowsWritten = $this->snapshotRepository->writeSnapshotForToday();

        if ($rowsWritten === 0) {
            throw new DatabaseOperationFailedException(
                operation: 'sku_popularity_ranking_snapshot',
                reason: 'no_active_config_row',
            );
        }

        $this->logger->info('SnapshotSkuPopularityRanking: completed', [
            'rows_written' => $rowsWritten,
        ]);
    }
}
