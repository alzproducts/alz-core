<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\SkippedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use Psr\Log\LoggerInterface;

final class UpdateSellingPriceBatchJob extends AbstractJob
{
    public int $timeout = 110;

    /**
     * @param IntId $loggedProductId
     * @param non-empty-list<UpdatePriceCommand> $commands
     */
    public function __construct(
        public readonly IntId $loggedProductId,
        public readonly array $commands,
        public readonly EarlierPrices $earlierPrices,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiResponseException
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function handle(UpdateProductSellingPricesUseCase $useCase, LoggerInterface $logger): void
    {
        try {
            $result = $useCase->execute($this->commands, earlierPrices: $this->earlierPrices);
        } catch (ValidationFailedException $e) {
            $this->fail($e);

            return;
        }

        $this->logNewerPricesKept($result->skipped, $logger);
        $this->logPermanentFailures($result->permanentFailures, $logger);

        $retryCause = $result->retryCause();

        if ($retryCause !== null) {
            throw $retryCause;
        }
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new FailOnPermanentFailures(),
        ];
    }

    /**
     * @param list<SkippedPriceUpdateResult> $skipped
     */
    private function logNewerPricesKept(array $skipped, LoggerInterface $logger): void
    {
        foreach ($skipped as $skip) {
            if ($skip->newerPriceKept) {
                $logger->warning('Bulk selling price update: SKU skipped, a newer price was saved after this change was queued', [
                    'product_id' => $this->loggedProductId->value,
                    'sku' => $skip->sku->value,
                ]);
            }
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
