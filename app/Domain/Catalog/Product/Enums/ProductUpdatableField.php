<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

enum ProductUpdatableField
{
    case Title;
    case Description;
    case MetaTitle;
    case MetaDescription;
    case Categories;
    case SortOrder;
}
