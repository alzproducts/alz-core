<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use Psr\Log\LoggerInterface;

final class UpdateSellingPriceBatchJob extends AbstractJob
{
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1200];

    public int $timeout = 110;

    /**
     * @param IntId $loggedProductId
     * @param non-empty-list<UpdatePriceCommand> $commands
     */
    public function __construct(
        public readonly IntId $loggedProductId,
        public readonly array $commands,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            new FailOnPermanentFailures(),
            ServiceCircuitBreaker::shopwired(),
            new HandleApiExceptions(),
        ];
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function handle(UpdateProductSellingPricesUseCase $useCase, LoggerInterface $logger): void
    {
        try {
            $result = $useCase->execute($this->commands);
        } catch (ValidationFailedException $e) {
            $this->fail($e);

            return;
        }

        $this->logPermanentFailures($result->permanentFailures, $logger);

        if ($result->temporaryFailures !== []) {
            throw new ExternalServiceUnavailableException('Shopwired');
        }
    }

    /**
     * @param list<FailedPriceUpdateResult> $failures
     */
    private function logPermanentFailures(array $failures, LoggerInterface $logger): void
    {
        if ($failures === []) {
            return;
        }

        $logger->error('Bulk selling price update: permanent per-SKU failures', [
            'product_id' => $this->loggedProductId->value,
            'failures' => \array_map(
                static fn(FailedPriceUpdateResult $failure): array => ['sku' => $failure->sku?->value, 'error' => $failure->error],
                $failures,
            ),
        ]);
    }
}
