<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\UseCases;

use App\Application\Contracts\LookupTableProviderInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class SyncLookupTableUseCase
{
    public function __construct(
        private LookupTableProviderInterface $provider,
        private MixpanelClientInterface $mixpanel,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws InvalidApiResponseException
     */
    public function execute(): void
    {
        $this->logger->info('Syncing Mixpanel lookup table');

        $tableKey = $this->provider->getTableKey();
        $sourceName = $this->provider->getSourceName();

        $this->logger->info('Starting lookup table sync', [
            'table_key' => $tableKey,
            'source' => $sourceName,
        ]);

        $rows = $this->provider->fetchRows();

        $this->logger->info('Retrieved data from source', [
            'table_key' => $tableKey,
            'source' => $sourceName,
            'row_count' => \count($rows),
        ]);

        if ($rows === []) {
            $this->logger->error('No data found from source - this may indicate an API issue or account misconfiguration', [
                'table_key' => $tableKey,
                'source' => $sourceName,
            ]);

            throw new UnexpectedApiResultException(
                $sourceName,
                "Expected at least one row for {$tableKey}, received empty result",
            );
        }

        $this->mixpanel->replaceLookupTable(
            $tableKey,
            $this->provider->getHeaders(),
            $rows,
        );

        $this->logger->info('Lookup table sync completed', [
            'table_key' => $tableKey,
            'source' => $sourceName,
            'rows_synced' => \count($rows),
        ]);
    }
}
