<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\SyncShippingOptionsFiltersUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShippingOptionsFiltersJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 120;
    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'sync-shipping-options-filters';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Frequent;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [];
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidEnumValueException
     */
    public function handle(SyncShippingOptionsFiltersUseCase $useCase): void
    {
        $useCase->execute();
    }

    protected function retryWindowSeconds(): int
    {
        // intentional: a run every ten minutes, so each ends before the next is queued.
        return 9 * 60;
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new FailOnPermanentFailures(),
        ];
    }
}
