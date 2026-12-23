<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Operations;

use App\Application\Operations\UseCases\RecordPricePeriodUseCase;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;

final class RecordPricePeriodJob extends AbstractJob
{
    public int $timeout = 30;

    public function __construct(
        public readonly Sku $sku,
        public readonly ProductRetailPricing $newPrices,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [];
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(RecordPricePeriodUseCase $useCase): void
    {
        $useCase->execute($this->sku, $this->newPrices);
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new FailOnPermanentFailures(),
        ];
    }
}
