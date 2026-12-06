<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Brand\Enums;

enum BrandUpdatableField
{
    case Title;
    case Description;
    case MetaTitle;
    case MetaDescription;
}
