<?php

declare(strict_types=1);

namespace App\Infrastructure\ParserFailureFixture;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use Throwable;

final class FixtureDto extends Data {}

trait FailingResponseParserTrait
{
    public static function unguarded(string $dtoClass, mixed $data): Data
    {
        return $dtoClass::from($data); // error
    }

    public static function unguardedNamed(mixed $data): Data
    {
        return FixtureDto::from($data); // error
    }

    public static function silentCatch(string $dtoClass, mixed $data): Data
    {
        try {
            return $dtoClass::from($data);
        } catch (CannotCreateData $e) { // error
            throw new InvalidApiResponseException('Fixture', 'Bad data', $e);
        }
    }

    public static function swallowed(string $dtoClass, mixed $data): mixed
    {
        try {
            return $dtoClass::collect($data);
        } catch (Throwable $e) { // error
            self::logFailure($e->getMessage());

            return null;
        }
    }

    public static function silentRefusal(mixed $data): void
    {
        if (! \is_array($data)) {
            throw new InvalidApiResponseException('Fixture', 'Expected array'); // error
        }
    }

    public static function unguardedCollect(string $dtoClass, mixed $data): mixed
    {
        return $dtoClass::collect($data); // error
    }

    private static function logFailure(string $error): void
    {
        Log::critical('Parse failed', ['error' => $error]);
    }
}

final class CleanResponseParser
{
    public static function direct(string $dtoClass, mixed $data): Data
    {
        if (! \is_array($data)) {
            self::logFailure('Expected array');

            throw new InvalidApiResponseException('Fixture', 'Expected array');
        }

        try {
            return $dtoClass::from($data);
        } catch (CannotCreateData $e) {
            self::logFailure($e->getMessage());

            throw new InvalidApiResponseException('Fixture', 'Bad data', $e);
        }
    }

    /**
     * @param array<mixed> $items
     */
    public static function throughHelper(array $items): mixed
    {
        try {
            return \array_map(static fn(mixed $item): Data => FixtureDto::from($item), $items);
        } catch (CannotCreateData $e) {
            self::fail($e);
        }
    }

    private static function fail(CannotCreateData $e): never
    {
        self::logFailure($e->getMessage());

        throw new InvalidApiResponseException('Fixture', 'Bad data', $e);
    }

    private static function logFailure(string $error): void
    {
        Log::critical('Parse failed', ['error' => $error]);
    }
}

final class FixtureClient
{
    public static function build(mixed $data): Data
    {
        return FixtureDto::from($data);
    }
}
