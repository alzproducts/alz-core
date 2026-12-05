<?php

/** @noinspection PhpClassNamingConventionInspection */

declare(strict_types=1);

namespace App\Domain\CustomerService\Exceptions;

use App\Domain\Exceptions\DomainException;
use Override;

final class CustomerServiceAgentNotFoundException extends DomainException
{
    public function __construct(
        public readonly string $email,
    ) {
        parent::__construct('Customer service agent not found');
    }

    #[Override]
    public function context(): array
    {
        return ['email' => $this->email];
    }
}
