<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UpdateCostPriceBySupplier\UpdateCostPriceBySupplierUseCase;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\HandleDatabaseExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;

final class UpdateCostPriceBatchJob extends AbstractJob
{
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1200];

    public int $timeout = 60;

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     */
    public function __construct(
        public readonly string $supplierName,
        public readonly array $commands,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            new HandleDatabaseExceptions(),
            ServiceCircuitBreaker::linnworks(),
            new HandleApiExceptions(),
        ];
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(UpdateCostPriceBySupplierUseCase $useCase): void
    {
        try {
            $result = $useCase->execute($this->supplierName, $this->commands);
        } catch (ValidationFailedException $e) {
            $this->fail($e);

            return;
        }

        if ($result->isRetryableLinnworksOutage()) {
            throw new ExternalServiceUnavailableException('Linnworks');
        }
    }
}
