<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

enum CustomFieldValidationRule: int
{
    case Url = 1;
    case AlphaNumeric = 2;
    case Integer = 3;
}
