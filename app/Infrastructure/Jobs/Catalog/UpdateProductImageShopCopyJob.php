<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\DeriveProductVersionUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use DateTimeImmutable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class UpdateProductImageShopCopyJob extends AbstractJob
{
    private const int OVERLAP_RELEASE_SECONDS = 10;

    // intentional: outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int OVERLAP_LOCK_EXPIRE_SECONDS = 120;

    public int $tries = 3;

    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 110;

    public function __construct(
        public readonly Uuid $imageId,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            // intentional: a slow run for an older master must not overwrite the copy of a newer one.
            new WithoutOverlapping($this->imageId->value)
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter(self::OVERLAP_LOCK_EXPIRE_SECONDS),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(4)->toDateTimeImmutable();
    }

    /**
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(DeriveProductVersionUseCase $useCase): void
    {
        try {
            $useCase->execute($this->imageId);
        } catch (RecordNotFoundException|ValidationFailedException $e) {
            $this->fail($e);
        }
    }
}
