<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use App\Infrastructure\HelpScout\Responses\PageResponse;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Exceptions\CannotCreateData;

final class HelpScoutResponseParser
{
    private const string SERVICE_NAME = 'HelpScout';

    /**
     * @template T of Data
     *
     * @param class-string<T> $dtoClass
     *
     * @return array<T>
     *
     * @throws InvalidApiResponseException
     */
    public static function parseEmbeddedCollection(mixed $json, string $key, string $dtoClass): array
    {
        self::validateArrayResponse($json, $key);

        /** @var array<mixed> $json */
        $embedded = self::extractEmbedded($json, $key);

        /** @var array<T> */
        return self::parseArrayResponse($embedded, $dtoClass)->all();
    }

    /**
     * @template TDto of Data&DomainConvertibleInterface
     *
     * @param class-string<TDto> $dtoClass
     *
     * @return list<object>
     *
     * @throws InvalidApiResponseException
     */
    public static function parseEmbeddedCollectionToDomain(
        Response $response,
        string $key,
        string $dtoClass,
    ): array {
        /** @var array<TDto> $dtos */
        $dtos = self::parseEmbeddedCollection($response->json(), $key, $dtoClass);

        return \array_values(\array_map(
            static fn(DomainConvertibleInterface $dto): object => $dto->toDomain(),
            $dtos,
        ));
    }

    /**
     * @template TDto of Data&DomainConvertibleInterface
     *
     * @param class-string<TDto> $dtoClass
     * @param Closure(TDto): bool $predicate
     *
     * @throws InvalidApiResponseException
     */
    public static function findDomainInEmbeddedCollection(
        Response $response,
        string $key,
        string $dtoClass,
        Closure $predicate,
    ): ?object {
        /** @var array<TDto> $items */
        $items = self::parseEmbeddedCollection($response->json(), $key, $dtoClass);

        $found = \array_find($items, $predicate);

        return ($found instanceof DomainConvertibleInterface) ? $found->toDomain() : null;
    }

    /**
     * @throws InvalidApiResponseException
     */
    public static function parsePage(Response $response): PageResponse
    {
        $json = $response->json();
        self::validateArrayResponse($json, 'page');

        try {
            /** @var array<mixed> $json */
            return PageResponse::from($json['page'] ?? []);
        } /** @noinspection PhpRedundantCatchClauseInspection */ catch (CannotCreateData $e) {
            self::logParsingFailure($e->getMessage(), $json);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'API returned invalid page data',
                previous: $e,
            );
        }
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function validateArrayResponse(mixed $json, string $context): void
    {
        if (!\is_array($json)) {
            self::logParsingFailure("Expected array response for {$context}", $json);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: "Expected array response for {$context}",
            );
        }
    }

    /**
     * @param array<mixed> $json
     *
     * @return array<mixed>
     *
     * @throws InvalidApiResponseException
     */
    private static function extractEmbedded(array $json, string $key): array
    {
        $root = self::getEmbeddedRoot($json);

        return self::getEmbeddedResource($root, $key, $json);
    }

    /**
     * @param array<mixed> $json
     *
     * @return array<string, mixed>
     *
     * @throws InvalidApiResponseException
     */
    private static function getEmbeddedRoot(array $json): array
    {
        /** @var array<string, mixed>|null $root */
        $root = $json['_embedded'] ?? null;

        if ($root === null) {
            self::logParsingFailure('Missing _embedded in response', $json);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'Missing _embedded in response',
            );
        }

        return $root;
    }

    /**
     * @param array<string, mixed> $root
     * @param array<mixed> $json
     *
     * @return array<mixed>
     *
     * @throws InvalidApiResponseException
     */
    private static function getEmbeddedResource(array $root, string $key, array $json): array
    {
        /** @var array<mixed>|null $embedded */
        $embedded = $root[$key] ?? null;

        if ($embedded === null) {
            self::logParsingFailure("Missing _embedded.{$key} in response", $json);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: "Missing _embedded.{$key} in response",
            );
        }

        return $embedded;
    }

    /**
     * @template T of Data
     *
     * @param array<mixed> $data
     * @param class-string<T> $dtoClass
     *
     * @return DataCollection<int|string, T>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseArrayResponse(array $data, string $dtoClass): DataCollection
    {
        try {
            return $dtoClass::collect($data, DataCollection::class);
        } /** @noinspection PhpRedundantCatchClauseInspection */ catch (CannotCreateData $e) {
            self::logParsingFailure($e->getMessage(), $data);

            throw new InvalidApiResponseException(
                serviceName: self::SERVICE_NAME,
                message: 'API returned invalid data structure',
                previous: $e,
            );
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
