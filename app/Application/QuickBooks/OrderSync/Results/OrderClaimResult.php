<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Results;

use App\Application\QuickBooks\OrderSync\DTOs\ClaimedOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncResultDTO;

final readonly class OrderClaimResult
{
    /**
     * @param list<ClaimedOrderDTO>    $claimed
     * @param list<OrderSyncResultDTO> $refused
     */
    public function __construct(
        public array $claimed,
        public array $refused,
    ) {}

    /**
     * @param list<ClaimedOrderDTO|OrderSyncResultDTO> $orders
     */
    public static function of(array $orders): self
    {
        $claimed = [];
        $refused = [];
        foreach ($orders as $order) {
            if ($order instanceof ClaimedOrderDTO) {
                $claimed[] = $order;
            } else {
                $refused[] = $order;
            }
        }

        return new self($claimed, $refused);
    }
}
