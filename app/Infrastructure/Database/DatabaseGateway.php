<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use PDOException;
use Psr\Log\LoggerInterface;

final readonly class DatabaseGateway implements DatabaseGatewayInterface
{
    private const string SERVICE_NAME = 'Database';

    /**
     * @var list<string>
     */
    private const array TRANSIENT_ERROR_CODES = [
        '40001', '40P01',
        '57014',
        '57P01', '57P02', '57P03',
        '08000', '08003', '08006',
    ];

    public function __construct(
        private LoggerInterface $logger,
        private DatabaseManager $db,
    ) {}

    /**
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @phpstan-return T
     *
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function query(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException $e) {
            throw $this->handleUniqueConstraint($e);
        } catch (LostConnectionException $e) {
            throw $this->handleLostConnection($e);
        } catch (DeadlockException $e) {
            throw $this->handleDeadlock($e);
        } catch (QueryException $e) {
            throw $this->handleQueryException($e);
        } catch (PDOException $e) {
            throw $this->handlePdoException($e);
        }
    }

    /**
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @phpstan-return T
     *
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function transact(Closure $operation, int $attempts = 1): mixed
    {
        return $this->query(fn(): mixed => $this->db->transaction($operation, \max(1, $attempts)));
    }

    public function connection(?string $name = null): ConnectionInterface
    {
        return $this->db->connection($name);
    }

    /**
     * @param list<scalar|null> $bindings
     *
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function runSql(string $sql, array $bindings = []): int
    {
        return $this->query(fn(): int => $this->db->connection()->affectingStatement($sql, $bindings));
    }

    private function handleUniqueConstraint(UniqueConstraintViolationException $e): DuplicateRecordException
    {
        $this->logger->info('Unique constraint violation', [
            'service' => self::SERVICE_NAME,
            'sql' => $e->getSql(),
            'code' => $e->getCode(),
        ]);

        $table = self::extractTableName($e->getMessage());
        $constraint = self::extractConstraintName($e->getMessage());

        return new DuplicateRecordException($table, $constraint, $e);
    }

    private function handleLostConnection(LostConnectionException $e): ExternalServiceUnavailableException
    {
        $this->logger->error('Database connection lost', [
            'service' => self::SERVICE_NAME,
            'message' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, retryAfter: 30, previous: $e);
    }

    private function handleDeadlock(DeadlockException $e): ExternalServiceUnavailableException
    {
        $this->logger->warning('Database deadlock detected', [
            'service' => self::SERVICE_NAME,
            'message' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, retryAfter: 5, previous: $e);
    }

    private function handleQueryException(QueryException $e): DatabaseOperationFailedException|ExternalServiceUnavailableException
    {
        $sqlState = $this->extractSqlState($e);

        $this->logger->error('Database query failed', [
            'service' => self::SERVICE_NAME,
            'sql' => $e->getSql(),
            'code' => $e->getCode(),
            'sqlstate' => $sqlState,
        ]);

        if (($sqlState !== null) && self::isTransientError($sqlState)) {
            return new ExternalServiceUnavailableException(self::SERVICE_NAME, retryAfter: 10, previous: $e);
        }

        return new DatabaseOperationFailedException(
            operation: 'query',
            reason: $e->getMessage(),
            previous: $e,
        );
    }

    private function handlePdoException(PDOException $e): ExternalServiceUnavailableException
    {
        $this->logger->error('PDO exception occurred', [
            'service' => self::SERVICE_NAME,
            'message' => $e->getMessage(),
            'code' => $e->getCode(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, retryAfter: 30, previous: $e);
    }

    private function extractSqlState(QueryException $e): ?string
    {
        $previous = $e->getPrevious();

        if (!$previous instanceof PDOException) {
            return null;
        }

        $code = $previous->getCode();
        if (\is_string($code) && $code !== '' && $code !== '0') {
            return $code;
        }

        // Connection-time PDOExceptions (PDO::connect) return integer driver
        // codes instead of SQLSTATE strings. Parse from the standardised
        // "SQLSTATE[XXXXX]" prefix in the message as a fallback.
        if (\preg_match('/SQLSTATE\[(\w{5})]/', $previous->getMessage(), $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private static function isTransientError(string $sqlState): bool
    {
        if (\in_array($sqlState, self::TRANSIENT_ERROR_CODES, true)) {
            return true;
        }

        return \str_starts_with($sqlState, '08');
    }

    private static function extractTableName(string $message): string
    {
        if (\preg_match('/relation "([^"]+)"/', $message, $matches) === 1) {
            return $matches[1];
        }

        if (\preg_match('/table "([^"]+)"/', $message, $matches) === 1) {
            return $matches[1];
        }

        return 'unknown';
    }

    private static function extractConstraintName(string $message): string
    {
        if (\preg_match('/constraint "([^"]+)"/', $message, $matches) === 1) {
            return $matches[1];
        }

        if (\preg_match('/unique constraint "([^"]+)"/', $message, $matches) === 1) {
            return $matches[1];
        }

        return 'unknown';
    }
}
