<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Category\Enums;

enum CategoryUpdatableField
{
    case Title;
    case Description;
    case MetaTitle;
    case MetaDescription;
    case Description2;
}
