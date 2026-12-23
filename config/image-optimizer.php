<?php

declare(strict_types=1);

use Spatie\ImageOptimizer\Optimizers\Jpegoptim;

return [

    'optimizers' => [
        // intentional: no quality cap (-m), so jpegoptim repacks a file without lowering the quality it was saved at
        Jpegoptim::class => [
            '--strip-all',
            '--all-progressive',
        ],
    ],

];
