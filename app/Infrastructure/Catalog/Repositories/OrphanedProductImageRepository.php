<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Contracts\Catalog\OrphanedProductImageRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Database\DatabaseGateway;
use DateTimeImmutable;
use DateTimeInterface;
use Override;

final readonly class OrphanedProductImageRepository implements OrphanedProductImageRepositoryInterface
{
    /** An image that never reached a product counts from when its record was made. */
    private const string IS_ORPHANED = <<<'SQL'
        (
            coalesce(i.last_associated_at, i.created_at) <= :unused_since
            AND NOT EXISTS (
                SELECT 1 FROM catalog.product_image_masters m
                WHERE m.product_image_id = i.id AND m.created_at > :unused_since
            )
            AND EXISTS (
                SELECT 1 FROM catalog.inactive_products x
                WHERE x.product_external_id = i.product_external_id AND x.inactive_since <= :unused_since
            )
            AND NOT EXISTS (
                SELECT 1 FROM catalog.products_view p
                WHERE p.external_id = i.product_external_id
                    AND p.images @> jsonb_build_array(jsonb_build_object('id', i.shopwired_image_id))
            )
        )
        SQL;

    private const string CANCEL_SQL = 'UPDATE catalog.product_images i SET pending_cleanup_at = NULL, updated_at = now()
        WHERE i.pending_cleanup_at IS NOT NULL AND NOT ' . self::IS_ORPHANED;

    private const string SCHEDULE_SQL = 'UPDATE catalog.product_images i SET pending_cleanup_at = :cleanup_at, updated_at = now()
        WHERE i.pending_cleanup_at IS NULL AND ' . self::IS_ORPHANED;

    private const string DUE_SQL = 'SELECT id FROM catalog.product_images WHERE pending_cleanup_at <= :now ORDER BY pending_cleanup_at, id';

    private const string LOCK_SQL = 'SELECT id FROM catalog.product_images WHERE id = :image_id FOR UPDATE';

    private const string STILL_DUE_SQL = 'SELECT i.id FROM catalog.product_images i
        WHERE i.id = :image_id AND i.pending_cleanup_at <= :now AND ' . self::IS_ORPHANED;

    public function __construct(
        private DatabaseGateway $dbGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function cancelCleanups(DateTimeImmutable $unusedSince): int
    {
        return $this->update(self::CANCEL_SQL, ['unused_since' => self::timestamp($unusedSince)]);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function scheduleCleanups(DateTimeImmutable $unusedSince, DateTimeImmutable $cleanupAt): int
    {
        return $this->update(self::SCHEDULE_SQL, ['unused_since' => self::timestamp($unusedSince), 'cleanup_at' => self::timestamp($cleanupAt)]);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function dueForCleanup(DateTimeImmutable $now): array
    {
        return $this->ids(self::DUE_SQL, ['now' => self::timestamp($now)]);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function lockForCleanup(Uuid $imageId, DateTimeImmutable $unusedSince, DateTimeImmutable $now): bool
    {
        // intentional: locked first, so the check sees what a sync that held the lock has saved.
        $this->ids(self::LOCK_SQL, ['image_id' => $imageId->value]);

        return $this->ids(self::STILL_DUE_SQL, [
            'image_id' => $imageId->value,
            'unused_since' => self::timestamp($unusedSince),
            'now' => self::timestamp($now),
        ]) !== [];
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function delete(Uuid $imageId): void
    {
        $this->dbGateway->runSql('DELETE FROM catalog.product_image_masters WHERE product_image_id = ?', [$imageId->value]);
        $this->dbGateway->runSql('DELETE FROM catalog.product_images WHERE id = ?', [$imageId->value]);
    }

    /**
     * @param array<string, string> $bindings
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function update(string $sql, array $bindings): int
    {
        return $this->dbGateway->query(fn(): int => $this->dbGateway->connection()->update($sql, $bindings));
    }

    /**
     * @param array<string, string> $bindings
     *
     * @return list<Uuid>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function ids(string $sql, array $bindings): array
    {
        /** @var list<object{id: string}> $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select($sql, $bindings));

        return \array_map(static fn(object $row): Uuid => new Uuid($row->id), $rows);
    }

    private static function timestamp(DateTimeImmutable $time): string
    {
        return $time->format(DateTimeInterface::RFC3339_EXTENDED);
    }
}
