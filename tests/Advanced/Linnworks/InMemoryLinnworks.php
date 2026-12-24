<?php

declare(strict_types=1);

namespace Tests\Advanced\Linnworks;

use App\Infrastructure\Linnworks\LinnworksParamConverter;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use LogicException;
use Webmozart\Assert\Assert;

/**
 * The Linnworks supplier table behind its web API. A write replaces the whole row, so a field it leaves out is cleared.
 *
 * @phpstan-import-type StockItem from StockItemList
 * @phpstan-import-type SupplierRow from StockItemList
 */
final class InMemoryLinnworks
{
    /** @var array<string, array<string, SupplierRow>> */
    private array $rows = [];

    /**
     * @param list<StockItem> $items
     * @param bool $looksUpIdsInCapitals whether the SKU and supplier look-ups give ids in capitals
     * @param bool $listsIdsInCapitals whether the supplier rows give ids in capitals
     */
    public function __construct(
        private readonly array $items,
        private readonly bool $looksUpIdsInCapitals,
        private readonly bool $listsIdsInCapitals,
    ) {
        foreach ($items as $item) {
            foreach ($item['rows'] as $row) {
                $this->store($row);
            }
        }
    }

    /**
     * @return array<string, array<string, SupplierRow>> by stock item id, then supplier id
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function answer(string $endpoint, array $data = []): Response
    {
        $answer = match ($endpoint) {
            '/api/Inventory/GetStockItemIdsBySKU' => ['Items' => $this->stockItemIds($data['SKUS'] ?? null)],
            '/api/Inventory/GetSuppliers' => $this->suppliers(),
            '/api/Inventory/GetStockSupplierStatsBulk' => $this->rowsOf($data['inventoryItemIds'] ?? null),
            '/api/Inventory/UpdateStockSupplierStat' => $this->update($data),
            default => throw new LogicException("Unexpected Linnworks call: {$endpoint}"),
        };

        return new Response(new PsrResponse(200, [], \json_encode($answer, JSON_THROW_ON_ERROR)));
    }

    /**
     * @return list<array{StockItemId: string, SKU: string}>
     */
    private function stockItemIds(mixed $skus): array
    {
        Assert::isArray($skus);

        $found = [];
        foreach ($this->items as $item) {
            if ($item['isInLinnworks'] && \in_array($item['sku'], $skus, true)) {
                $found[] = ['StockItemId' => self::idText($item['id'], $this->looksUpIdsInCapitals), 'SKU' => $item['sku']];
            }
        }

        return $found;
    }

    /**
     * @return list<array{pkSupplierID: string, SupplierName: string}>
     */
    private function suppliers(): array
    {
        $suppliers = [];
        foreach (StockItemList::SUPPLIER_IDS as $name => $id) {
            $suppliers[] = ['pkSupplierID' => self::idText($id, $this->looksUpIdsInCapitals), 'SupplierName' => $name];
        }

        return $suppliers;
    }

    /**
     * @return list<SupplierRow>
     */
    private function rowsOf(mixed $stockItemIds): array
    {
        Assert::isArray($stockItemIds);
        Assert::allString($stockItemIds);

        $found = [];
        foreach (\array_map(\mb_strtolower(...), $stockItemIds) as $stockItemId) {
            foreach ($this->rows[$stockItemId] ?? [] as $supplierId => $row) {
                $found[] = [
                    ...$row,
                    'StockItemId' => self::idText($stockItemId, $this->listsIdsInCapitals),
                    'SupplierID' => self::idText($supplierId, $this->listsIdsInCapitals),
                ];
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function update(array $params): null
    {
        /** @var array<string, scalar|array<mixed>|null> $params */
        $sent = LinnworksParamConverter::convertToFormParams($params, 'UpdateStockSupplierStat')['itemSuppliers'] ?? null;
        Assert::string($sent);

        $rows = \json_decode($sent, true, flags: JSON_THROW_ON_ERROR);
        Assert::isList($rows);
        foreach ($rows as $row) {
            Assert::isMap($row);
            Assert::allNullOrScalar($row);
            $this->store($row);
        }

        return null;
    }

    /**
     * @param SupplierRow $row
     */
    private function store(array $row): void
    {
        $stockItemId = \mb_strtolower((string) ($row['StockItemId'] ?? ''));
        $supplierId = \mb_strtolower((string) ($row['SupplierID'] ?? ''));

        // intentional: JSON does not tell 5 from 5.0, so every number is held as a float.
        $this->rows[$stockItemId][$supplierId] = \array_map(
            static fn(string|int|float|bool|null $value): string|float|bool|null => \is_int($value) ? (float) $value : $value,
            [...\array_fill_keys(StockItemList::FIELDS, null), ...$row, 'StockItemId' => $stockItemId, 'SupplierID' => $supplierId],
        );
    }

    private static function idText(string $id, bool $inCapitals): string
    {
        return $inCapitals ? \mb_strtoupper($id) : $id;
    }
}
