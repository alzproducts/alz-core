<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\OrderRefund;

use App\Application\OrderRefund\UseCases\ReconcileRefundsUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

final class ReconcileRefundsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 50;

    public int $uniqueFor = 120;

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::High->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Once;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [];
    }

    /**
     * @throws Throwable
     */
    public function handle(ReconcileRefundsUseCase $useCase): void
    {
        $useCase->execute(CarbonImmutable::now()->toDateTimeImmutable());
    }
}
