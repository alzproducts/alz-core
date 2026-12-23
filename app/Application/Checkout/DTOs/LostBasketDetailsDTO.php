<?php

declare(strict_types=1);

namespace App\Application\Checkout\DTOs;

use App\Application\Checkout\Enums\LostBasketDetailsStatus;
use DateTimeImmutable;

final readonly class LostBasketDetailsDTO
{
    public function __construct(
        public LostBasketDetailsStatus $status,
        public ?string $giftNote = null,
        public ?DateTimeImmutable $deliveryDate = null,
        public ?string $vatReliefName = null,
    ) {}
}
