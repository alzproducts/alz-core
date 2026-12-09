<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api;

use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\Catalog\CustomFields\Exceptions\AdminOnlyCustomFieldWriteException;
use App\Presentation\Http\Middleware\EnsureRoleTierMiddleware;
use Illuminate\Http\Request;

/**
 * MUST be registered before InternalApiExceptionMapper::render, which answers every
 * api/* JSON request: Laravel stops at the first callback returning a response.
 */
final class AdminOnlyCustomFieldWriteExceptionMapper
{
    public static function logThenRenderDefault(AdminOnlyCustomFieldWriteException $e, Request $request): null
    {
        $user = $request->attributes->get(AuthenticatedUser::REQUEST_ATTRIBUTE);

        EnsureRoleTierMiddleware::logRejection(
            $request,
            $user instanceof AuthenticatedUser ? $user : null,
            ['field' => $e->fieldName],
        );

        return null;
    }
}
