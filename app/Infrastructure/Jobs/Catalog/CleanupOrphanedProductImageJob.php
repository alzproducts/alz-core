<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\DeleteOrphanedImageUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;

/**
 * An image it gives up on is queued again by the next monthly run.
 */
final class CleanupOrphanedProductImageJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 110;

    public int $uniqueFor = 3600;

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
        return [];
    }

    /**
     * @throws StorageOperationFailedException
     * @throws DatabaseExceptionInterface
     */
    public function handle(DeleteOrphanedImageUseCase $useCase): void
    {
        $useCase->execute($this->imageId, \now()->toDateTimeImmutable());
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
        ];
    }
}
