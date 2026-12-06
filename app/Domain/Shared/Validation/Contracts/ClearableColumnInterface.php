<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Contracts;

use BackedEnum;

interface ClearableColumnInterface extends BackedEnum
{
    public function isClearable(): bool;
}
