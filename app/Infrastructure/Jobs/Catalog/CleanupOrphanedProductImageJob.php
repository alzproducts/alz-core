<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\DeleteOrphanedImageUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use Illuminate\Contracts\Queue\ShouldBeUnique;

/**
 * An image it gives up on is queued again by the next monthly run.
 */
final class CleanupOrphanedProductImageJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 110;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly Uuid $imageId,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
            ...parent::middleware(),
            new HandleApiExceptions(),
        ];
    }

    /**
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(DeleteOrphanedImageUseCase $useCase): void
    {
        $useCase->execute($this->imageId, \now()->toDateTimeImmutable());
    }
}
