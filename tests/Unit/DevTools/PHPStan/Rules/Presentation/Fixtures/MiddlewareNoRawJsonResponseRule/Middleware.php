<?php

declare(strict_types=1);

namespace App\Presentation\Http\RuleFixture;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RejectingMiddleware
{
    public function handle(Request $request): JsonResponse
    {
        if ($request->isMethod('DELETE')) {
            return new JsonResponse(['error' => 'Forbidden'], 403); // error
        }

        if ($request->isMethod('PUT')) {
            return \response()->json(['error' => 'Forbidden'], 403); // error
        }

        return new JsonResponse(['data' => []]);
    }
}

final readonly class ErrorBodyHelper
{
    public function reject(): JsonResponse
    {
        return new JsonResponse(['error' => 'Forbidden'], 403);
    }
}
