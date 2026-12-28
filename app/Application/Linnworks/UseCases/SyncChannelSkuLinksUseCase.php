<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\ChannelSkuLinkRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class SyncChannelSkuLinksUseCase
{
    public function __construct(
        private StockDashboardsClientInterface $stockDashboardsClient,
        private ChannelSkuLinkRepositoryInterface $linkRepository,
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
    public function execute(): void
    {
        $this->logger->info('Starting Linnworks channel SKU link sync');

        $links = $this->stockDashboardsClient->getChannelSkuLinks();

        // intentional: Linnworks always holds channel links, so zero rows is a Linnworks-side fault; mirroring it would wipe the table.
        if ($links === []) {
            $this->logger->warning('Linnworks channel SKU link sync skipped: Linnworks returned no links');

            return;
        }

        $deleted = $this->linkRepository->mirror($links);

        $this->logger->info('Linnworks channel SKU link sync completed', [
            'fetched' => \count($links),
            'deleted' => $deleted,
        ]);
    }
}
