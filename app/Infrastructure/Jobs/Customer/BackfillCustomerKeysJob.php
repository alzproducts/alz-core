<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Customer;

use App\Application\Customer\UseCases\BackfillCustomerKeysUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class BackfillCustomerKeysJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 7200;

    public int $uniqueFor = 7500;

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Background->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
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
     * @throws InvalidConfigurationException
     */
    public function handle(BackfillCustomerKeysUseCase $useCase): void
    {
        $useCase->execute();
    }
}
