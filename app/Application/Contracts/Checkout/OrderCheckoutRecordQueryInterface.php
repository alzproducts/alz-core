<?php

declare(strict_types=1);

namespace App\Application\Contracts\Checkout;

use App\Application\Checkout\DTOs\OrderCheckoutRecordDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\ValueObjects\IntId;

interface OrderCheckoutRecordQueryInterface
{
    /**
     * @return OrderCheckoutRecordDTO|null Null when the order is not stored
     *
     * @throws DatabaseExceptionInterface
     * @throws MalformedStoredDataException
     */
    public function find(IntId $shopwiredOrderId): ?OrderCheckoutRecordDTO;
}
