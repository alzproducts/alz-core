<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds\Enums;

/** @see https://learn.microsoft.com/en-us/advertising/customer-management-service/operation-error-codes */
enum BingAdsFaultCode: int
{
    case InvalidCredentials = 105;
    case UserIsNotAuthorized = 106;
    case InvalidOAuthAccessToken = 109;
    case CallRateExceeded = 117;
    case InsufficientPermissions = 123;
    case QuotaExceeded = 207;

    public function isAuthFailure(): bool
    {
        return match ($this) {
            self::InvalidCredentials, self::UserIsNotAuthorized, self::InvalidOAuthAccessToken, self::InsufficientPermissions => true,
            self::CallRateExceeded, self::QuotaExceeded => false,
        };
    }

    public function isRateLimit(): bool
    {
        return match ($this) {
            self::CallRateExceeded, self::QuotaExceeded => true,
            self::InvalidCredentials, self::UserIsNotAuthorized, self::InvalidOAuthAccessToken, self::InsufficientPermissions => false,
        };
    }
}
