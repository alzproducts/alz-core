<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

enum ProductImageStatus: string
{
    /** The newest upload is not in the shop yet. */
    case Processing = 'processing';

    case Live = 'live';

    case Failed = 'failed';
}
