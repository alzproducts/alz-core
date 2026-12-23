<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Contracts;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ValidatorInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function validate(): DescribableValidationResultInterface;
}
