<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\OrderRefund;

use App\Application\OrderRefund\UseCases\RecordFailedRefundStepUseCase;
use App\Application\OrderRefund\UseCases\RunRefundStepUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

/**
 * One step after the ShopWired refund, retried alone. When its tries run out the step is listed as failed.
 */
final class ProcessRefundStepJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 80;

    /** Outlasts the job's four-hour retry window. */
    public int $uniqueFor = 15000;

    public function __construct(
        public readonly string $staffRefundId,
        public readonly RefundStep $step,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    public function uniqueId(): string
    {
        return "{$this->staffRefundId}:{$this->step->value}";
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return match ($this->step) {
            RefundStep::ShopWired, RefundStep::Status => [Vendor::Shopwired],
            RefundStep::Linnworks => [Vendor::Linnworks],
            RefundStep::Receipt => [],
        };
    }

    /**
     * @throws Throwable
     */
    public function handle(RunRefundStepUseCase $useCase): void
    {
        $useCase->execute($this->staffRefundId, $this->step, CarbonImmutable::now()->toDateTimeImmutable());
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function failed(Throwable $exception): void
    {
        /** @var RecordFailedRefundStepUseCase $useCase */
        $useCase = \app(RecordFailedRefundStepUseCase::class);
        $useCase->execute($this->staffRefundId, $this->step, $exception, CarbonImmutable::now()->toDateTimeImmutable());
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [new FailOnPermanentFailures()];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        // intentional: the receipt step calls QuickBooks, which has no breaker to name in vendors().
        return $this->step === RefundStep::Receipt ? [new HandleApiExceptions()] : [];
    }
}
