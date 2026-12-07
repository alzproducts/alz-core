<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class DeleteCustomerUseCase
{
    public function __construct(
        private CustomerRepositoryInterface $customerRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(int $webhookId, IntId $customerId): void
    {
        $this->logger->info('Processing customer delete webhook', ['webhook_id' => $webhookId, 'subject_id' => $customerId->value]);
        $context = ['webhook_id' => $webhookId, 'subject_id' => $customerId->value];

        try {
            $this->customerRepository->deleteByExternalId($customerId);
        } catch (RecordNotFoundException) {
            $this->logger->info('Customer already deleted — skipping', $context);

            return;
        }

        $this->logger->info('Customer deleted via webhook', $context);
    }
}
