<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Contracts;

interface ValidatorInterface
{
    public function validate(): DescribableValidationResultInterface;
}
