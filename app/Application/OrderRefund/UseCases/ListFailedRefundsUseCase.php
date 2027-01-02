<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\FailedRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\FailedRefundDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Psr\Log\LoggerInterface;

final readonly class ListFailedRefundsUseCase
{
    public function __construct(
        private FailedRefundRepositoryInterface $failures,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<FailedRefundDTO> newest first
     *
     * @throws DatabaseExceptionInterface
     */
    public function execute(): array
    {
        $this->logger->info('Listing failed refunds');

        return $this->failures->all();
    }
}
