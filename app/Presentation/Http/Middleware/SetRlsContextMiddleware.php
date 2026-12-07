<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Domain\Access\ValueObjects\AuthenticatedUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * intentional: sets `request.jwt.claims` on every request, `{}` when unauthenticated, because
 * Octane reuses the session-scoped connection and would otherwise leak the previous request's claims.
 *
 * MUST run AFTER ValidateSupabaseJwtMiddleware (requires authenticated_user).
 */
final readonly class SetRlsContextMiddleware
{
    /**
     * @param Closure(Request): Response $next
     *
     * @throws JsonException If JWT claims cannot be encoded
     * @throws RuntimeException If database statement fails
     */
    public function handle(Request $request, Closure $next): Response
    {
        $authenticatedUser = $request->attributes->get(AuthenticatedUser::REQUEST_ATTRIBUTE);
        $claims = $this->buildRlsClaims($authenticatedUser);

        DB::connection('pgsql_rls')->statement(
            "SELECT set_config('request.jwt.claims', ?, false)",
            [$claims],
        );

        return $next($request);
    }

    /**
     * @throws JsonException If JWT claims cannot be encoded
     * @throws RuntimeException If Context facade fails
     */
    private function buildRlsClaims(mixed $authenticatedUser): string
    {
        if ($authenticatedUser instanceof AuthenticatedUser) {
            Context::add('rls_user_id', $authenticatedUser->id);

            return \json_encode(['sub' => $authenticatedUser->id], JSON_THROW_ON_ERROR);
        }

        return '{}';
    }
}
