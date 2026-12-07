<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use RuntimeException;

interface EmailValidationServiceInterface
{
    /**
     * @throws RuntimeException
     */
    public function looksDeliverable(string $email): bool;
}
