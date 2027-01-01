<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Resolvers;

use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\ValidationFailedException;
use Throwable;

final class RefundFailureReasonResolver
{
    private const string UNKNOWN = 'Something went wrong in alz-core. The logs hold the details.';

    public static function resolve(Throwable $failure): string
    {
        return match (true) {
            $failure instanceof ValidationFailedException => $failure->reason,
            $failure instanceof UnexpectedApiResultException => "{$failure->serviceName}: {$failure->reason}",
            $failure instanceof AbstractApiException => "{$failure->serviceName}: {$failure->getMessage()}",
            default => self::UNKNOWN,
        };
    }
}
