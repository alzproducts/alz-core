<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Database;

use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Database\TransientSqlState;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Throwable;

#[CoversClass(DatabaseGateway::class)]
#[CoversClass(TransientSqlState::class)]
final class DatabaseGatewayPdoExceptionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sqlStates(): iterable
    {
        yield 'serialization failure' => ['40001', true];
        yield 'deadlock' => ['40P01', true];
        yield 'query canceled' => ['57014', true];
        yield 'admin shutdown' => ['57P01', true];
        yield 'crash shutdown' => ['57P02', true];
        yield 'cannot connect now' => ['57P03', true];
        yield 'connection failure' => ['08006', true];
        yield 'any connection exception class code' => ['08P01', true];
        yield 'invalid password' => ['28P01', false];
        yield 'syntax error' => ['42601', false];
        yield 'undefined table' => ['42P01', false];
    }

    #[Test]
    #[DataProvider('sqlStates')]
    public function transient_states_are_the_named_ones_and_the_connection_class(string $sqlState, bool $transient): void
    {
        self::assertSame($transient, TransientSqlState::matches($sqlState));
    }

    #[Test]
    public function a_raw_pdo_connection_failure_is_retryable(): void
    {
        $thrown = $this->thrownFor(new PDOException('SQLSTATE[08006] [7] connection to server failed: timeout expired'));

        self::assertInstanceOf(ExternalServiceUnavailableException::class, $thrown);
    }

    #[Test]
    public function a_raw_pdo_permanent_failure_is_not_retried(): void
    {
        $thrown = $this->thrownFor(new PDOException('SQLSTATE[28P01] [7] password authentication failed for user "app"'));

        self::assertInstanceOf(DatabaseOperationFailedException::class, $thrown);
        self::assertStringContainsString('password authentication failed', $thrown->reason);
    }

    #[Test]
    public function a_raw_pdo_failure_without_a_sqlstate_is_not_retried(): void
    {
        $thrown = $this->thrownFor(new PDOException('could not find driver'));

        self::assertInstanceOf(DatabaseOperationFailedException::class, $thrown);
    }

    /**
     * @return iterable<string, array{Throwable, int}>
     */
    public static function outages(): iterable
    {
        yield 'lost connection' => [new LostConnectionException('Lost connection'), 30];
        yield 'deadlock' => [new DeadlockException('Deadlock detected'), 5];
        yield 'query error with a transient SQL state' => [self::queryError('57014'), 10];
        yield 'PDO error with a transient SQL state' => [self::pdoError('08006'), 30];
    }

    /**
     * @return iterable<string, array{Throwable, class-string<DatabaseExceptionInterface>}>
     */
    public static function databaseFailures(): iterable
    {
        foreach (self::outages() as $name => [$failure]) {
            yield $name => [$failure, DatabaseUnavailableException::class];
        }

        yield 'unique constraint broken' => [
            new UniqueConstraintViolationException('pgsql', 'INSERT', [], self::pdoError('23505')),
            DuplicateRecordException::class,
        ];
        yield 'any other query error' => [self::queryError('42601'), DatabaseOperationFailedException::class];
        yield 'any other PDO error' => [self::pdoError('28P01'), DatabaseOperationFailedException::class];
    }

    /**
     * @param class-string<DatabaseExceptionInterface> $expected
     */
    #[Test]
    #[DataProvider('databaseFailures')]
    public function every_database_failure_is_a_database_exception(Throwable $failure, string $expected): void
    {
        self::assertInstanceOf($expected, $this->thrownFor($failure));
    }

    #[Test]
    #[DataProvider('outages')]
    public function a_database_outage_keeps_its_wait(Throwable $failure, int $wait): void
    {
        $thrown = $this->thrownFor($failure);

        self::assertInstanceOf(ExternalServiceUnavailableException::class, $thrown);
        self::assertSame('Database', $thrown->serviceName);
        self::assertSame($wait, $thrown->retryAfter);
    }

    private static function queryError(string $sqlState): QueryException
    {
        return new QueryException('pgsql', 'SELECT 1', [], self::pdoError($sqlState));
    }

    private static function pdoError(string $sqlState): PDOException
    {
        return new PDOException("SQLSTATE[{$sqlState}] [7] failed");
    }

    private function thrownFor(Throwable $exception): DatabaseExceptionInterface
    {
        $gateway = new DatabaseGateway(new NullLogger(), Mockery::mock(DatabaseManager::class));

        try {
            $gateway->query(static fn() => throw $exception);
        } catch (DatabaseExceptionInterface $e) {
            self::assertSame($exception, $e->getPrevious());

            return $e;
        }

        self::fail('No exception was thrown');
    }
}
