<?php

declare(strict_types=1);

return [
    'list_fragments' => [
        'release' => env(
            'RAILWAY_GIT_COMMIT_SHA',
            in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'dev' : null,
        ),
    ],
];
