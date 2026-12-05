<?php

declare(strict_types=1);

namespace App\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Queue;

final class QueueHealthController
{
    private const array QUEUES = ['high', 'default', 'low', 'bulk', 'background'];

    public function __invoke(): JsonResponse
    {
        $depths = [];

        foreach (self::QUEUES as $queue) {
            $depths[$queue] = Queue::size($queue);
        }

        $totalDepth = \array_sum($depths);

        return new JsonResponse([
            'status' => 'ok',
            'queues' => $depths,
            'total_depth' => $totalDepth,
        ]);
    }
}
