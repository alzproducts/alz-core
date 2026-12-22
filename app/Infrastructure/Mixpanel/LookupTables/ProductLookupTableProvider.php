<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\LookupTables;

use App\Application\Contracts\LookupTableProviderInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;

final readonly class ProductLookupTableProvider implements LookupTableProviderInterface
{
    private const string QUERY = 'SELECT sku, group_identifier, title, default_category, default_supplier'
        . ' FROM catalog.product_enrichment_view ORDER BY sku';

    public function __construct(
        private DatabaseGateway $database,
    ) {}

    public function getTableKey(): string
    {
        return 'product_enrichment';
    }

    public function getSourceName(): string
    {
        return 'Linnworks/ShopWired';
    }

    /**
     * @return list<string>
     */
    public function getHeaders(): array
    {
        return ['sku', 'group_identifier', 'title', 'default_category', 'default_supplier'];
    }

    /**
     * @return list<list<string>>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function fetchRows(): array
    {
        /** @var list<object{sku: string, group_identifier: string, title: string, default_category: string|null, default_supplier: string|null}> $results */
        $results = $this->database->query(
            fn(): array => $this->database->connection()->select(self::QUERY),
        );

        return \array_map(
            static fn(object $row): array => [
                $row->sku,
                $row->group_identifier,
                $row->title,
                $row->default_category ?? '',
                $row->default_supplier ?? '',
            ],
            $results,
        );
    }
}
