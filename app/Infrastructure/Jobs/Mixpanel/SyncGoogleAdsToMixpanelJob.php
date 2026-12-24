<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Mixpanel;

use App\Application\AdSpend\UseCases\SyncAdSpendUseCase;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use DateTimeImmutable;

final class SyncGoogleAdsToMixpanelJob extends AbstractJob
{
    public int $timeout = 300;

    public function __construct(
        private readonly DateTimeImmutable $from,
        private readonly DateTimeImmutable $to,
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
        return [Vendor::GoogleAds, Vendor::Mixpanel];
    }

    public function handle(SyncAdSpendUseCase $useCase): void
    {
        $useCase->execute(new DateRange($this->from, $this->to));
    }
}
