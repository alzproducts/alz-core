<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\DeriveProductVersionUseCase;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class UpdateProductImageShopCopyJob extends AbstractJob implements ShouldBeUniqueUntilProcessing
{
    private const int OVERLAP_RELEASE_SECONDS = 10;

    // intentional: outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int OVERLAP_LOCK_EXPIRE_SECONDS = 120;

    public int $timeout = 110;

    public int $uniqueFor = 4 * 3600;

    public function __construct(
        public readonly Uuid $imageId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    /**
     * A waiting job makes the copy from whichever master is current when it runs, so a second one has nothing to add.
     */
    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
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
    public function handle(DeriveProductVersionUseCase $useCase): void
    {
        try {
            $useCase->execute($this->imageId);
        } catch (RecordNotFoundException|ValidationFailedException $e) {
            $this->fail($e);
        }
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
            // intentional: a slow run for an older master must not overwrite the copy of a newer one.
            new WithoutOverlapping($this->imageId->value)
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter(self::OVERLAP_LOCK_EXPIRE_SECONDS),
        ];
    }
}
