<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UseCases\SyncLinnworksCursorUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncLinnworksOrdersByCursorJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 90;

    public int $uniqueFor = 120;

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    public function uniqueId(): string
    {
        return 'sync-linnworks-orders-cursor';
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
    public function handle(SyncLinnworksCursorUseCase $useCase): void
    {
        $useCase->execute();
    }
}
