<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UseCases\SyncCompositeStockItemFlagsUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncCompositeStockItemFlagsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return 'sync-composite-stock-item-flags';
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
    public function handle(SyncCompositeStockItemFlagsUseCase $useCase): void
    {
        $useCase->execute();
    }
}
