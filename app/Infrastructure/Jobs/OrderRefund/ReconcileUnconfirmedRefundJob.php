<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\OrderRefund;

use App\Application\OrderRefund\UseCases\LookUpUnconfirmedRefundUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

/**
 * One look for an unconfirmed refund. The sweep queues the next one, so this never retries.
 */
final class ReconcileUnconfirmedRefundJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly string $staffRefundId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::High->value);
    }

    public function uniqueId(): string
    {
        return $this->staffRefundId;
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
    public function handle(LookUpUnconfirmedRefundUseCase $useCase): void
    {
        $useCase->execute($this->staffRefundId, CarbonImmutable::now()->toDateTimeImmutable());
    }
}
