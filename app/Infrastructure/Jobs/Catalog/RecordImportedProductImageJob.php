<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\ImportShopwiredImageUseCase;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

final class RecordImportedProductImageJob extends AbstractJob implements ShouldBeUnique
{
    private const string GAVE_UP_REASON = 'The import failed on every attempt.';

    public int $timeout = 110;

    public int $uniqueFor = 24 * 3600;

    public function __construct(
        public readonly Uuid $imageId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        // intentional: ShopWired's image host is not its API, so its failures must not hold the API's jobs.
        return [];
    }

    /**
     * @throws StorageOperationFailedException
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     */
    public function handle(ImportShopwiredImageUseCase $useCase): void
    {
        try {
            $useCase->execute($this->imageId);
        } catch (RecordNotFoundException $e) {
            $this->fail($e);
        }
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function failed(Throwable $exception): void
    {
        \app(ProductImageImportRepositoryInterface::class)->recordFailure($this->imageId, self::GAVE_UP_REASON);
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredImageDownload(),
        ];
    }
}
