<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

/** A step that takes a master to the shop, or a removed image out of it. */
enum ProductImageStep: string
{
    case MakeShopCopy = 'make_shop_copy';
    case UploadToShopwired = 'upload_to_shopwired';
    case RemoveFromShopwired = 'remove_from_shopwired';
}
