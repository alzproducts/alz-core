<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Inventory;

use App\Application\Inventory\UseCases\UpdateSkuUseCase;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Inventory\SkuGenerationFailedException;
use App\Domain\Exceptions\Inventory\SkuUpdateFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * SKU updates run one at a time so two jobs never take the same Linnworks auto-generated item number.
 * A job that finds the lock held is released back onto the queue, never dropped; retryUntil(), not
 * $tries, bounds how long it may keep waiting.
 */
final class UpdateSkuJob extends AbstractJob
{
    public const string LINNWORKS_NEW_ITEM_NUMBER_LOCK = 'linnworks-new-item-number';

    private const int LOCK_WAIT_RELEASE_SECONDS = 10;

    /** Outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short. */
    private const int LOCK_EXPIRE_SECONDS = 120;

    public int $timeout = 110;

    public function __construct(
        public readonly UpdateSkuCommand $command,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Linnworks, Vendor::Shopwired];
    }

    /**
     * @throws Throwable
     */
    public function handle(UpdateSkuUseCase $useCase): void
    {
        try {
            $useCase->execute($this->command);
        } catch (DatabaseUnavailableException $e) {
            throw $e;
        } catch (SkuUpdateFailedException|InvalidSkuException|SkuGenerationFailedException|DatabaseExceptionInterface $e) {
            $this->fail($e);
        }
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new WithoutOverlapping(self::LINNWORKS_NEW_ITEM_NUMBER_LOCK)
                ->releaseAfter(self::LOCK_WAIT_RELEASE_SECONDS)
                ->expireAfter(self::LOCK_EXPIRE_SECONDS),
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
