<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use App\Infrastructure\Jobs\Middleware\ProductCategoryWriteLock;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;

final class ReconcileProductSaleStateJob extends AbstractJob
{
    public int $timeout = 60;

    public function __construct(
        public readonly IntId $productId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::CurrentState;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
    }

    /**
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws MissingRequiredDataException
     */
    public function handle(ReconcileProductSaleStateUseCase $useCase): void
    {
        $useCase->execute($this->productId);
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            ProductCategoryWriteLock::forProduct($this->productId),
            new FailOnPermanentFailures(),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApi(),
        ];
    }
}
