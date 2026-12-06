<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

enum CustomFieldItemType: string
{
    case Product = 'product';
    case Category = 'category';
    case Customer = 'customer';
    case Brand = 'brand';
    case Order = 'order';
    case Page = 'page';
    case BlogPost = 'blog_post';
}
