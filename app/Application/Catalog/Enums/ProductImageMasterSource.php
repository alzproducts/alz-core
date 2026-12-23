<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

enum ProductImageMasterSource: string
{
    /** Copied from ShopWired, which had already compressed it. */
    case Imported = 'imported';

    /** Uploaded by staff. */
    case Uploaded = 'uploaded';
}
