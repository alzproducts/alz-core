<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Database;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Database\TransientSqlState;
use Illuminate\Database\DatabaseManager;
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

    private function thrownFor(PDOException $exception): Throwable
    {
        $gateway = new DatabaseGateway(new NullLogger(), Mockery::mock(DatabaseManager::class));

        try {
            $gateway->query(static fn() => throw $exception);
        } catch (DatabaseOperationFailedException|ExternalServiceUnavailableException $e) {
            self::assertSame($exception, $e->getPrevious());

            return $e;
        }

        self::fail('No exception was thrown');
    }
}
