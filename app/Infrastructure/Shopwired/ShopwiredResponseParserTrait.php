<?php

/** @noinspection PhpPossiblePolymorphicInvocationInspection */
/** @noinspection PhpRedundantCatchClauseInspection - CannotCreateData can be thrown by Spatie Data */

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Exceptions\CannotCreateData;

/**
 * @internal
 */
trait ShopwiredResponseParserTrait
{
    private const string SERVICE_NAME = 'Shopwired';

    /**
     * @template T of Data
     *
     * @param class-string<T> $dtoClass
     *
     * @return DataCollection<int|string, T>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseArrayResponse(mixed $data, string $dtoClass): DataCollection
    {
        if (! \is_array($data)) {
            self::logParsingFailure('Expected array response', $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'Expected array response',
            );
        }

        try {
            return $dtoClass::collect($data, DataCollection::class);
        } catch (CannotCreateData $e) {
            self::logParsingFailure($e->getMessage(), $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'API returned invalid data structure',
                previous: $e,
            );
        }
    }

    /**
     * @template T of Data
     *
     * @param class-string<T> $dtoClass
     *
     * @return T
     *
     * @throws InvalidApiResponseException
     */
    private static function parseSingleResponse(mixed $data, string $dtoClass): Data
    {
        if (! \is_array($data)) {
            self::logParsingFailure('Expected object response', $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'Expected object response',
            );
        }

        try {
            return $dtoClass::from($data);
        } catch (CannotCreateData $e) {
            self::logParsingFailure($e->getMessage(), $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'API returned invalid data structure',
                previous: $e,
            );
        }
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
        /** @var T $dto */
        $dto = self::parseSingleResponse($data, $dtoClass);

        return $dto->toDomain();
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
    private static function parseArrayToDomain(mixed $data, string $dtoClass): array
    {
        $dtos = self::parseArrayResponse($data, $dtoClass);

        $result = [];
        foreach ($dtos as $dto) {
            /** @var T $dto */
            $result[] = $dto->toDomain();
        }

        return $result;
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
    private static function parseWrappedArrayToDomain(mixed $data, string $dtoClass, string $key = 'items'): array
    {
        if (! \is_array($data)) {
            self::logParsingFailure("Expected wrapped response with '{$key}' key", $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: "Expected wrapped response with '{$key}' key",
            );
        }

        $items = $data[$key] ?? [];

        if (! \is_array($items)) {
            self::logParsingFailure("Expected '{$key}' to be an array", $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: "Expected '{$key}' to be an array",
            );
        }

        return self::parseArrayToDomain($items, $dtoClass);
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function parseCountResponse(mixed $data): int
    {
        if (! \is_array($data) || ! isset($data['count']) || ! \is_int($data['count'])) {
            self::logParsingFailure('Expected count response with integer count field', $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'Expected count response',
            );
        }

        return $data['count'];
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function parseUpdatedResponse(mixed $data): int
    {
        if (! \is_array($data) || ! isset($data['updated']) || ! \is_int($data['updated']) || ($data['updated'] < 0)) {
            self::logParsingFailure('Expected updated response with non-negative integer updated field', $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'Expected updated response',
            );
        }

        return $data['updated'];
    }

    private static function logParsingFailure(string $error, mixed $data): void
    {
        Log::critical(self::SERVICE_NAME . ' API response validation failed', [
            'error' => $error,
            'raw_response' => $data,
        ]);
    }
}
