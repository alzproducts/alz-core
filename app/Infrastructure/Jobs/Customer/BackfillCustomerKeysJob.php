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
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class BackfillCustomerKeysJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 1;

    public int $timeout = 7200;

    public int $uniqueFor = 7500;

    public function __construct()
    {
        $this->onQueue(QueueName::Background->value);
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
