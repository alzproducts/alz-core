<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\ContactForm;

use App\Application\ContactSubmission\UseCases\CleanupStaleContactActionsUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class CleanupStaleContactActionsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 110;

    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return 'cleanup-stale-contact-actions';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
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
     */
    public function handle(CleanupStaleContactActionsUseCase $useCase): void
    {
        $useCase->execute();
    }
}
