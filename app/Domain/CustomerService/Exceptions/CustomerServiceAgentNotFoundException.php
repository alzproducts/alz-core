<?php

/** @noinspection PhpClassNamingConventionInspection */

declare(strict_types=1);

namespace App\Domain\CustomerService\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class CustomerServiceAgentNotFoundException extends AbstractDomainException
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
