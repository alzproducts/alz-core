<?php

/** @noinspection PhpPossiblePolymorphicInvocationInspection - All DTOs are final classes */
/** @noinspection PhpRedundantCatchClauseInspection - CannotCreateData can be thrown by Spatie Data */

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Support;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Closure;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use Throwable;

/**
 * @internal
 */
trait LinnworksResponseParserTrait
{
    private const string SERVICE_NAME = 'Linnworks';

    /**
     * @template T of Data
     *
     * @param string $key
     * @param class-string<T> $dtoClass
     *
     * @return list<T>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseWrappedArray(mixed $data, string $dtoClass, string $key = 'Items'): array
    {
        if (!\is_array($data)) {
            self::throwParsingFailure("Expected wrapped response with '{$key}' key", $data);
        }

        $items = $data[$key] ?? [];

        if (!\is_array($items)) {
            self::throwParsingFailure("Expected '{$key}' to be an array", $data);
        }

        /** @var list<T> */
        return self::mapDtosFromArray($items, $dtoClass, $data);
    }

    /**
     * @template T of Data
     *
     * @param class-string<T> $dtoClass
     *
     * @return list<T>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseDirectArray(mixed $data, string $dtoClass): array
    {
        if (!\is_array($data) || !\array_is_list($data)) {
            self::throwParsingFailure('Expected direct array response', $data);
        }

        /** @var list<T> */
        return self::mapDtosFromArray($data, $dtoClass, $data);
    }

    /**
     * @template T of Data&DomainConvertibleInterface
     *
     * @param string $key
     * @param class-string<T> $dtoClass
     *
     * @return list<object>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseWrappedArrayToDomain(mixed $data, string $dtoClass, string $key = 'Items'): array
    {
        /** @var list<T> $dtos */
        $dtos = self::parseWrappedArray($data, $dtoClass, $key);

        return \array_map(
            static fn(DomainConvertibleInterface $dto): object => $dto->toDomain(),
            $dtos,
        );
    }

    /**
     * @template T of Data&DomainConvertibleInterface
     *
     * @param class-string<T> $dtoClass
     *
     * @return list<object>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseDirectArrayToDomain(mixed $data, string $dtoClass): array
    {
        /** @var list<T> $dtos */
        $dtos = self::parseDirectArray($data, $dtoClass);

        return \array_map(
            static fn(DomainConvertibleInterface $dto): object => $dto->toDomain(),
            $dtos,
        );
    }

    /**
     * @template T of Data&DomainConvertibleInterface
     *
     * @param class-string<T> $dtoClass
     *
     * @throws InvalidApiResponseException
     */
    private static function parseSingleToDomain(mixed $data, string $dtoClass): object
    {
        if ($data === null || !\is_array($data)) {
            self::throwParsingFailure('Expected object response', $data);
        }

        try {
            /** @var T $dto */
            $dto = $dtoClass::from($data);

            return $dto->toDomain();
        } catch (CannotCreateData $e) {
            self::throwParsingFailure($e->getMessage(), $data, $e);
        }
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidApiResponseException
     */
    private static function validateArrayResponse(mixed $data, string $context): array
    {
        if (!\is_array($data)) {
            self::logParsingFailure($context, $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: $context,
            );
        }

        return $data;
    }

    /**
     * @template T
     *
     * @param list<T> $items
     * @param Closure(T): ?string $keyExtractor
     *
     * @return array<string, list<T>>
     */
    private static function groupByGuid(array $items, Closure $keyExtractor): array
    {
        $grouped = [];

        foreach ($items as $item) {
            $key = $keyExtractor($item);

            if ($key !== null) {
                $grouped[\mb_strtolower($key)][] = $item;
            }
        }

        return $grouped;
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function throwParsingFailure(string $message, mixed $data, ?Throwable $previous = null): never
    {
        self::logParsingFailure($message, $data);

        throw new InvalidApiResponseException(
            serviceName: self::SERVICE_NAME,
            message: $previous !== null ? 'API returned invalid data structure' : $message,
            previous: $previous,
        );
    }

    /**
     * @template T of Data
     *
     * @param array<array-key, mixed> $items
     * @param class-string<T> $dtoClass
     *
     * @return list<T>
     *
     * @throws InvalidApiResponseException
     */
    private static function mapDtosFromArray(array $items, string $dtoClass, mixed $rawData): array
    {
        try {
            /** @var list<T> */
            return \array_values(\array_map(
                static fn(mixed $item): Data => $dtoClass::from($item),
                $items,
            ));
        } catch (CannotCreateData $e) {
            self::throwParsingFailure($e->getMessage(), $rawData, $e);
        }
    }

    private static function logParsingFailure(string $error, mixed $data): void
    {
        Log::critical(self::SERVICE_NAME . ' API response validation failed', [
            'error' => $error,
            'response_type' => \get_debug_type($data),
        ]);
    }
}
