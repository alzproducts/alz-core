<?php

declare(strict_types=1);

namespace App\Application\Customer\UseCases;

use App\Application\Contracts\Customer\CustomerKeyBackfillRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\InvalidConfigurationException;
use Psr\Log\LoggerInterface;

final readonly class BackfillCustomerKeysUseCase
{
    public function __construct(
        private CustomerKeyBackfillRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidConfigurationException
     */
    public function execute(): void
    {
        $this->logger->info('Backfilling customer keys on stored orders');

        $filled = $this->repository->fillMissing();

        $this->logger->info('Customer keys backfilled', ['orders_filled' => $filled]);
    }
}
