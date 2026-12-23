<?php

declare(strict_types=1);

use Spatie\ImageOptimizer\Optimizers\Jpegoptim;

return [

    'optimizers' => [
        // intentional: no quality cap (-m), so jpegoptim repacks a file without lowering the quality it was saved at
        Jpegoptim::class => [
            // intentional: not --strip-all, which drops the colour profile too and shifts the colours of a non-sRGB photo
            '--strip-com',
            '--strip-exif',
            '--strip-iptc',
            '--strip-xmp',
            '--all-progressive',
        ],
    ],

];
