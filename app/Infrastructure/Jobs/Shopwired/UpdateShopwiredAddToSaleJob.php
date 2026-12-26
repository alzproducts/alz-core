<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ProductCategoryWriteLock;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Queue\Middleware\Skip;

final class UpdateShopwiredAddToSaleJob extends AbstractJob
{
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1200];

    public int $timeout = 60;

    public function __construct(
        public readonly IntId $productId,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            ProductCategoryWriteLock::forProduct($this->productId),
            // @phpstan-ignore-next-line shipmonk.checkedExceptionInCallable (Skip invokes immediately; DB exceptions bubble to queue retry)
            Skip::when(fn(): bool => !\app(ProductRepositoryInterface::class)->findDetailedProductView($this->productId)->hasAnySale),
            new FailOnPermanentFailures(),
            ServiceRateLimiter::shopwiredApi(),
            ServiceCircuitBreaker::shopwired(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(2)->toDateTimeImmutable();
    }

    /**
     * @throws InvalidCustomFieldValueException
     * @throws SaleAppliedWithoutSettingsException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws MissingRequiredDataException
     */
    public function handle(AddProductToSaleUseCase $useCase): void
    {
        $useCase->execute($this->productId);
    }
}
