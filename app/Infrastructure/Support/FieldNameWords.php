<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

final class FieldNameWords
{
    private const string BOUNDARIES = '/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|[^A-Za-z0-9]+/';

    /**
     * `PostCode`, `postCode` and `post-code` all become `post_code`. Null when the name can't be split.
     */
    public static function split(string $fieldName): ?string
    {
        $words = \preg_replace(self::BOUNDARIES, '_', $fieldName);

        return $words === null ? null : \mb_strtolower($words);
    }
}
