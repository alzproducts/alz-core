<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Commands\ProductFilterChangeCommand;
use App\Application\Contracts\Catalog\VatReliefFilterQueryRepositoryInterface;
use App\Domain\Catalog\Product\Enums\VatReliefFilterValue;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Shopwired\Enums\FilterGroupOptionNo;
use Override;

/**
 * Queries the catalog.products_with_changed_vat_relief_filters Postgres view.
 *
 * All filtering and diff logic lives in the SQL view — this repository
 * is a trivial SELECT that maps rows to DTOs.
 */
final class VatReliefFilterQueryRepository implements VatReliefFilterQueryRepositoryInterface
{
    public function __construct(
        private readonly DatabaseGateway $dbGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return list<ProductFilterChangeCommand>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidEnumValueException
     */
    #[Override]
    public function getProductsWithChangedVatReliefFilters(): array
    {
        /** @var list<object{product_id: int, desired_filter_values: string}> $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway
            ->connection()
            ->select('SELECT product_id, desired_filter_values FROM catalog.products_with_changed_vat_relief_filters'));

        return self::mapRowsToCommands($rows, FilterGroupOptionNo::VatRelief->value);
    }

    /**
     * @param  list<object{product_id: int, desired_filter_values: string}>  $rows
     * @return list<ProductFilterChangeCommand>
     *
     * @throws InvalidEnumValueException
     */
    private static function mapRowsToCommands(array $rows, int $optionNo): array
    {
        return \array_map(
            static fn(object $row): ProductFilterChangeCommand => new ProductFilterChangeCommand(
                productId: IntId::from($row->product_id),
                optionNo: $optionNo,
                desiredFilterValues: VatReliefFilterValue::fromPostgresArray($row->desired_filter_values),
            ),
            $rows,
        );
    }
}
