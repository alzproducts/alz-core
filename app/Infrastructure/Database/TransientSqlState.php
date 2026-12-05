<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

enum TransientSqlState: string
{
    case SerializationFailure = '40001';
    case DeadlockDetected = '40P01';
    case QueryCanceled = '57014';
    case AdminShutdown = '57P01';
    case CrashShutdown = '57P02';
    case CannotConnectNow = '57P03';

    private const string CONNECTION_EXCEPTION_CLASS = '08';

    public static function matches(string $sqlState): bool
    {
        return self::tryFrom($sqlState) !== null || \str_starts_with($sqlState, self::CONNECTION_EXCEPTION_CLASS);
    }
}
