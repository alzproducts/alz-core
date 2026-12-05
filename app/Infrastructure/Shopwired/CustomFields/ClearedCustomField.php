<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\CustomFields;

final class ClearedCustomField
{
    public const string WIRE_VALUE = '';

    public static function isRequestedBy(mixed $value): bool
    {
        return $value === null;
    }
}
