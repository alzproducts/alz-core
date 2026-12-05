<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\CustomFieldClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldDefinitionRepositoryInterface;
use App\Application\Results\SyncResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use Psr\Log\LoggerInterface;

final readonly class SyncCustomFieldsUseCase
{
    public function __construct(
        private CustomFieldClientInterface $client,
        private CustomFieldDefinitionRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function execute(): SyncResult
    {
        $this->logger->info('Starting custom field definitions sync from ShopWired');

        $definitions = $this->client->listAll();
        $fetched = \count($definitions);

        $this->logger->debug('Fetched custom field definitions from API', [
            'count' => $fetched,
        ]);

        $saveResult = $this->repository->saveMany($definitions);

        if ($saveResult->hasFailures()) {
            $this->logger->error('Failed to save some custom field definitions to database', [
                'failed_count' => $saveResult->failed,
                'failed_ids' => $saveResult->failedReferences,
            ]);
        }

        $this->logger->info('Custom field sync completed', [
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
