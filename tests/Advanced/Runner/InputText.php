<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

/**
 * The same text for the same input on every run, whatever bytes its strings hold.
 */
final class InputText
{
    /**
     * @param array<mixed> $values
     */
    public static function of(array $values): string
    {
        \array_walk_recursive($values, static function (mixed &$value): void {
            $value = \is_string($value) ? self::readable($value) : $value;
        });

        return \json_encode(\array_values($values), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function readable(string $text): string
    {
        return \mb_check_encoding($text, 'UTF-8') ? $text : 'hex:' . \bin2hex($text);
    }
}
