<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\AdSpend;

use App\Application\AdSpend\UseCases\SyncAdProductDailySpendUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use DateTimeImmutable;

final class SyncAdProductDailySpendJob extends AbstractJob
{
    public int $timeout = 600;

    public function __construct(
        public readonly AdPlatform $platform,
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::forAdPlatform($this->platform)];
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(SyncAdProductDailySpendUseCase $useCase): void
    {
        $useCase->execute($this->platform, new DateRange($this->from, $this->to));
    }
}
