<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Support;

use BackedEnum;
use Spatie\LaravelData\Optional;

final class MergePatchMapper
{
    /**
     * @template TField of BackedEnum
     *
     * @param  list<array{0: TField, 1: Optional|string|int|bool|null}> $properties
     * @return array{array<string, scalar>, list<TField>}
     */
    public static function buildMaps(array $properties): array
    {
        $valuesToSet = [];
        $columnsToClear = [];

        foreach ($properties as [$column, $value]) {
            if ($value instanceof Optional) {
                continue;
            }

            if ($value === null) {
                $columnsToClear[] = $column;

                continue;
            }

            $valuesToSet[(string) $column->value] = $value;
        }

        return [$valuesToSet, $columnsToClear];
    }
}
