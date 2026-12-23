<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UseCases\SyncOrderRefundsAndReturnsUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncLinnworksRefundsReturnsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 3600;

    public int $uniqueFor = 7200;

    public function __construct(
        public readonly ?DateRange $window = null,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    // intentional: one id for both modes, so a windowed run never overlaps the full sync's delete of absent rows.
    public function uniqueId(): string
    {
        return 'sync-linnworks-refunds-returns';
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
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
    public function handle(SyncOrderRefundsAndReturnsUseCase $useCase): void
    {
        $useCase->sync($this->window);
    }
}
