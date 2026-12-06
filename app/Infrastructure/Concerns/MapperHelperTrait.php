<?php

declare(strict_types=1);

namespace App\Infrastructure\Concerns;

use BackedEnum;
use Illuminate\Support\Facades\Log;

trait MapperHelperTrait
{
    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enumClass
     * @param T               $fallback
     *
     * @return T
     */
    protected static function buildEnum(
        string $enumClass,
        string|int $value,
        BackedEnum $fallback,
        EnumLogContext $logContext,
    ): BackedEnum {
        /** @var T|null $result */
        $result = $enumClass::tryFrom($value);

        if ($result === null) {
            Log::error("Unknown {$enumClass} in database - possible API change", [
                'external_id' => $logContext->externalId,
                $logContext->fieldName => $value,
            ]);

            return $fallback;
        }

        return $result;
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enumClass
     *
     * @return T|null
     */
    protected static function buildNullableEnum(
        string $enumClass,
        string|int|null $value,
        EnumLogContext $logContext,
    ): ?BackedEnum {
        if ($value === null) {
            return null;
        }

        /** @var T|null $result */
        $result = $enumClass::tryFrom($value);

        if ($result === null) {
            Log::error("Unknown {$enumClass} in database - possible API change", [
                'external_id' => $logContext->externalId,
                $logContext->fieldName => $value,
            ]);
        }

        return $result;
    }
}
