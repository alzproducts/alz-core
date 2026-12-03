<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Support;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Strict parsing of the text values a Linnworks dashboard SQL row carries.
 */
final class LinnworksSqlValueParser
{
    private const string NIL_GUID = '00000000-0000-0000-0000-000000000000';

    /**
     * @throws InvalidApiResponseException When the value is not an integer
     */
    public static function integer(string $value): int
    {
        $parsed = \filter_var($value, \FILTER_VALIDATE_INT);

        return $parsed === false ? throw self::malformed() : $parsed;
    }

    /**
     * @return numeric-string
     *
     * @throws InvalidApiResponseException When the value is not numeric
     */
    public static function decimal(string $value): string
    {
        return \is_numeric($value) ? $value : throw self::malformed();
    }

    /**
     * @throws InvalidApiResponseException When the value is absent or not a date
     */
    public static function requiredDate(?string $value): DateTimeImmutable
    {
        return LinnworksDateParser::parse($value) ?? throw self::malformed();
    }

    /**
     * @throws InvalidApiResponseException When the value is not a uuid
     */
    public static function guid(string $value): Guid
    {
        try {
            return new Guid($value);
        } catch (InvalidArgumentException $e) {
            throw self::malformed($e);
        }
    }

    /**
     * @throws InvalidApiResponseException When a present value is not a uuid
     */
    public static function optionalGuid(?string $value): ?Guid
    {
        $id = self::optionalId($value);

        return $id === null ? null : self::guid($id);
    }

    /**
     * Linnworks marks an absent link with null, an empty string, the nil GUID or, on an int key, zero.
     */
    public static function optionalId(?string $value): ?string
    {
        return \in_array($value, [null, '', '0', self::NIL_GUID], true) ? null : $value;
    }

    private static function malformed(?InvalidArgumentException $previous = null): InvalidApiResponseException
    {
        return new InvalidApiResponseException('Linnworks', 'SQL row value malformed', $previous);
    }
}
