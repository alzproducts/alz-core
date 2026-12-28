<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\ReviewsIo;

use App\Application\ReviewsIo\UseCases\SyncProductRatingsUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use RuntimeException;

final class SyncProductRatingsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 900;
    public int $uniqueFor = 1200;

    public function uniqueId(): string
    {
        return 'sync-product-ratings';
    }

    public function __construct()
    {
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
        return [Vendor::ReviewsIo];
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function handle(SyncProductRatingsUseCase $useCase): void
    {
        $useCase->execute();
    }
}
