<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final readonly class SetRequestContextMiddleware
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws RuntimeException If UUID generation fails
     */
    public function handle(Request $request, Closure $next): Response
    {
        Context::add('trace_id', (string) Str::uuid());

        return $next($request);
    }
}
