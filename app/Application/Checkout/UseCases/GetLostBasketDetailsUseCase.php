<?php

declare(strict_types=1);

namespace App\Application\Checkout\UseCases;

use App\Application\Checkout\DTOs\LostBasketDetailsDTO;
use App\Application\Checkout\Enums\LostBasketDetailsStatus;
use App\Application\Checkout\Services\LostBasketDetailsService;
use App\Application\Contracts\Checkout\OrderCheckoutRecordQueryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class GetLostBasketDetailsUseCase
{
    public function __construct(
        private OrderCheckoutRecordQueryInterface $records,
        private LostBasketDetailsService $lostDetails,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MalformedStoredDataException
     */
    public function execute(IntId $shopwiredOrderId): LostBasketDetailsDTO
    {
        $this->logger->info('Looking up the basket details an order lost');

        $record = $this->records->find($shopwiredOrderId);

        if ($record === null) {
            return new LostBasketDetailsDTO(LostBasketDetailsStatus::OrderNotReceived);
        }

        if ($record->fitsOnTotalOnly) {
            $this->logger->info('Order fits a logged basket on total only', [
                'shopwired_order_id' => $shopwiredOrderId->value,
            ]);
        }

        return $this->lostDetails->resolve($record);
    }
}
