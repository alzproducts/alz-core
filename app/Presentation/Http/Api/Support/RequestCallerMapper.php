<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Support;

use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use Illuminate\Http\Request;

/**
 * Caller identity lives only in Presentation: use cases stay caller-independent.
 */
final class RequestCallerMapper
{
    public static function user(Request $request): ?AuthenticatedUser
    {
        $user = $request->attributes->get(AuthenticatedUser::REQUEST_ATTRIBUTE);

        return $user instanceof AuthenticatedUser ? $user : null;
    }

    /**
     * A request with no authenticated user gets restricted access.
     */
    public static function fieldAccess(Request $request): FieldAccess
    {
        return FieldAccess::forRoleName(self::user($request)?->roleName);
    }
}
