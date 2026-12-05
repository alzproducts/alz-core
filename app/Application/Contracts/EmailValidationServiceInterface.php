<?php

declare(strict_types=1);

namespace App\Application\Contracts;

interface EmailValidationServiceInterface
{
    public function isValid(string $email): bool;
}
