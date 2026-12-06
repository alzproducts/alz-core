<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

enum CustomFieldValueSelectType: string
{
    case Category = 'category';
    case Brand = 'brand';
    case Product = 'product';
}
