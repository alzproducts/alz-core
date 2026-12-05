<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\FilterGroupClientInterface;
use App\Application\Contracts\Shopwired\FilterGroupRepositoryInterface;
use App\Application\Results\SyncResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class SyncFilterGroupsUseCase
{
    public function __construct(
        private FilterGroupClientInterface $client,
        private FilterGroupRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws RuntimeException
     */
    public function execute(): SyncResult
    {
        $this->logger->info('Starting filter group definitions sync from ShopWired');

        $definitions = $this->client->listAll();
        $fetched = \count($definitions);

        $this->logger->debug('Fetched filter group definitions from API', [
            'count' => $fetched,
        ]);

        if ($fetched === 0) {
            throw new RuntimeException('ShopWired returned zero filter groups - this is unexpected');
        }

        $saveResult = $this->repository->saveMany($definitions);

        if ($saveResult->hasFailures()) {
            $this->logger->error('Failed to save some filter group definitions to database', [
                'failed_count' => $saveResult->failed,
                'failed_ids' => $saveResult->failedReferences,
            ]);
        }

        $this->logger->info('Filter group sync completed', [
            'fetched' => $fetched,
            'saved' => $saveResult->succeeded,
            'failed' => $saveResult->failed,
        ]);

        return new SyncResult(
            fetched: $fetched,
            saved: $saveResult->succeeded,
            failed: $saveResult->failed,
            failedReferences: $saveResult->failedReferences,
        );
    }
}
