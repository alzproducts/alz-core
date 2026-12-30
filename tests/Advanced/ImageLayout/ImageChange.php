<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageLayout;

enum ImageChange: string
{
    case Replacement = 'replacement';
    case Removal = 'removal';

    /** As the removal job works: its layout holds the variations' pictures and no places. */
    case RemovalWithoutPlaces = 'removal without places';
}
