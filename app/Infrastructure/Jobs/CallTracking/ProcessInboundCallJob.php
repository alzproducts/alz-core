<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\CallTracking;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingCallRepositoryInterface;
use App\Application\Conversion\CallTracking\UseCases\ProcessInboundCallUseCase;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Middleware\Skip;

final class ProcessInboundCallJob extends AbstractJob implements ShouldBeEncrypted, ShouldBeUnique
{
    private const int RETRY_WINDOW_SECONDS = 14400;

    public int $timeout = 60;

    // intentional: held across every retry, so a repeated webhook cannot run beside a delayed attempt
    public int $uniqueFor = self::RETRY_WINDOW_SECONDS;

    public function __construct(
        public readonly string $callSid,
        public readonly string $callerPhoneNumber,
        public readonly string $trackingNumberDialled,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::High->value);
    }

    public function uniqueId(): string
    {
        return $this->callSid;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::HelpScout];
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws InsufficientDataException
     */
    public function handle(ProcessInboundCallUseCase $useCase): void
    {
        $useCase->execute(
            $this->callSid,
            $this->callerPhoneNumber,
            $this->trackingNumberDialled,
        );
    }

    protected function retryWindowSeconds(): int
    {
        // intentional: as long as $uniqueFor, so a repeated webhook cannot run beside a delayed attempt.
        return self::RETRY_WINDOW_SECONDS;
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            // @phpstan-ignore-next-line shipmonk.checkedExceptionInCallable (Skip invokes immediately; DB exceptions bubble to queue retry)
            Skip::when(fn(): bool => \app(CallTrackingCallRepositoryInterface::class)->isFullyProcessed($this->callSid)),
        ];
    }
}
