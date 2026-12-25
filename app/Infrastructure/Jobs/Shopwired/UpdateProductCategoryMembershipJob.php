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
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ProductCategoryWriteLock;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;

final class UpdateProductCategoryMembershipJob extends AbstractJob
{
    public int $tries = 6;

    public int $maxExceptions = 3;
    /** @var array<int> */
    public array $backoff = [60, 300, 900];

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
        $this->onQueue(QueueName::Bulk->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            ProductCategoryWriteLock::forProduct($this->productId),
            ServiceRateLimiter::shopwiredApiBulk(),
            ServiceCircuitBreaker::shopwired(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(4)->toDateTimeImmutable();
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
}
