<?php

declare(strict_types=1);

namespace App\Application\Customer\UseCases;

use App\Application\Contracts\Customer\CustomerKeyBackfillRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use Psr\Log\LoggerInterface;

final readonly class BackfillCustomerKeysUseCase
{
    public function __construct(
        private CustomerKeyBackfillRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws InvalidConfigurationException
     */
    public function execute(): void
    {
        $this->logger->info('Backfilling customer keys on stored orders');

        $filled = $this->repository->fillMissing();

        $this->logger->info('Customer keys backfilled', ['orders_filled' => $filled]);
    }
}
