<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

enum ProductType: string
{
    case Main = 'main';
    case Variation = 'variation';
}
