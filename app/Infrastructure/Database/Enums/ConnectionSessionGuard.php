<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Enums;

enum ConnectionSessionGuard: string
{
    case RequireRlsUser = 'require_rls_user';
    case ResetJwtClaims = 'reset_jwt_claims';

    public const string CONFIG_KEY = 'session_guard';
}
