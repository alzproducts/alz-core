<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UseCases\SyncArchivedStockItemFlagsUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncArchivedStockItemFlagsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return 'sync-archived-stock-item-flags';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Frequent;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Linnworks];
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(SyncArchivedStockItemFlagsUseCase $useCase): void
    {
        $useCase->execute();
    }
}
