<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\OrderRefund;

use App\Application\OrderRefund\UseCases\RecordUnconfirmedRefundUseCase;
use App\Application\OrderRefund\UseCases\SendRefundUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Runs once: the refund's own row decides whether it may be sent, and a second run finds it no longer queued.
 */
final class ProcessOrderRefundJob extends AbstractJob
{
    public int $timeout = 80;

    public function __construct(
        public readonly string $staffRefundId,
    ) {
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
    public function handle(SendRefundUseCase $useCase): void
    {
        $useCase->execute($this->staffRefundId, CarbonImmutable::now()->toDateTimeImmutable());
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function failed(Throwable $exception): void
    {
        /** @var RecordUnconfirmedRefundUseCase $useCase */
        $useCase = \app(RecordUnconfirmedRefundUseCase::class);
        $useCase->execute($this->staffRefundId, CarbonImmutable::now()->toDateTimeImmutable());
    }
}
