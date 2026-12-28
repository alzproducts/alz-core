<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Inventory;

use App\Application\Inventory\UseCases\SyncDeltaStockToShopwiredUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ReleaseOnLockTimeout;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncDeltaStockToShopwiredJob extends AbstractJob implements ShouldBeUnique
{
    private const int LOCK_WAIT_RELEASE_SECONDS = 30;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return 'sync-delta-stock-to-shopwired';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Frequent;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Linnworks, Vendor::Shopwired];
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws LockAcquisitionException
     */
    public function handle(SyncDeltaStockToShopwiredUseCase $useCase): void
    {
        $useCase->execute();
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            new ReleaseOnLockTimeout(self::LOCK_WAIT_RELEASE_SECONDS),
        ];
    }
}
