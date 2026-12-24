<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Conversion\CallTracking;

use App\Application\Conversion\CallTracking\UseCases\ProcessCallLeadConversionUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractClaimedActionJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Override;

final class ProcessCallLeadConversionJob extends AbstractClaimedActionJob implements ShouldBeEncrypted
{
    public int $timeout = 60;

    public function __construct(
        public readonly string $visitId,
        public readonly string $actionId,
        public readonly string $callerPhone,
        public readonly AdPlatform $platform,
    ) {
        $this->onQueue(QueueName::Default->value);
    }

    public function uniqueId(): string
    {
        return $this->visitId . ':' . $this->platform->value;
    }

    #[Override]
    protected function circuitBreaker(): ServiceCircuitBreaker
    {
        return ServiceCircuitBreaker::forAdPlatform($this->platform);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(ProcessCallLeadConversionUseCase $useCase): void
    {
        try {
            $useCase->execute($this->visitId, $this->actionId, $this->callerPhone, $this->platform);
        } catch (AbstractDataException|UnsupportedConversionTypeException $e) {
            $this->fail($e);
        }
    }
}
