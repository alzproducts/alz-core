<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\CategoryMembership\UseCases\UpdateProductCategoryMembershipUseCase;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ProductCategoryWriteLock;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;

final class UpdateProductCategoryMembershipJob extends AbstractJob
{
    public int $timeout = 60;

    /**
     * @param  list<IntId>  $addCategoryIds
     * @param  list<IntId>  $removeCategoryIds
     */
    public function __construct(
        public readonly IntId $productId,
        public readonly array $addCategoryIds,
        public readonly array $removeCategoryIds,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function handle(UpdateProductCategoryMembershipUseCase $useCase): void
    {
        $useCase->execute($this->productId, $this->addCategoryIds, $this->removeCategoryIds);
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            ProductCategoryWriteLock::forProduct($this->productId),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApiBulk(),
        ];
    }
}
