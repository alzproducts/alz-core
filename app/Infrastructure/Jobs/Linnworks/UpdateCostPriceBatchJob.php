<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UpdateCostPriceBySupplier\UpdateCostPriceBySupplierUseCase;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;

final class UpdateCostPriceBatchJob extends AbstractJob
{
    public int $timeout = 60;

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     */
    public function __construct(
        public readonly string $supplierName,
        public readonly array $commands,
        public readonly EarlierPrices $earlierCosts,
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
        return [Vendor::Linnworks];
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     */
    public function handle(UpdateCostPriceBySupplierUseCase $useCase): void
    {
        try {
            $result = $useCase->execute($this->supplierName, $this->commands, $this->earlierCosts);
        } catch (ValidationFailedException $e) {
            $this->fail($e);

            return;
        }

        if ($result->linnworksOutage !== null) {
            throw $result->linnworksOutage;
        }
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new FailOnPermanentFailures(),
        ];
    }
}
