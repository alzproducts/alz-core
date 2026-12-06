<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\Customer\ValueObjects\Customer;

final readonly class WebhookCustomerResultDTO
{
    /**
     * @param list<string> $presentEmbeds
     */
    public function __construct(
        public Customer $customer,
        public array $presentEmbeds,
    ) {}
}
