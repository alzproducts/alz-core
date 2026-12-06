<?php

declare(strict_types=1);

namespace App\Infrastructure\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Webmozart\Assert\Assert;

/**
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait QueriesJsonbColumnsTrait
{
    /**
     * @param  Builder<static>  $query
     * @param  literal-string  $column
     * @param  literal-string  $key
     */
    public function scopeWhereJsonbIsArray(Builder $query, string $column, string $key): void
    {
        self::assertSafeIdentifier($column);
        self::assertSafeIdentifier($key);

        $query->getQuery()->whereRaw("jsonb_typeof({$column}->'{$key}') = 'array'");
    }

    /**
     * @param  Builder<static>  $query
     * @param  literal-string  $column
     * @param  literal-string  $key
     */
    public function scopeWhereJsonbArrayNotEmpty(Builder $query, string $column, string $key): void
    {
        self::assertSafeIdentifier($column);
        self::assertSafeIdentifier($key);

        $query->getQuery()->whereRaw(
            "jsonb_typeof({$column}->'{$key}') = 'array' AND jsonb_array_length({$column}->'{$key}') > 0",
        );
    }

    private static function assertSafeIdentifier(string $value): void
    {
        Assert::regex($value, '/^[a-zA-Z_][a-zA-Z0-9_]*$/', 'JSONB scope identifier must be alphanumeric: %s');
    }
}
