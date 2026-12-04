<?php

declare(strict_types=1);

namespace Verify\LinnworksFake;

use PDO;
use PDOException;
use Random\RandomException;

/**
 * The verify stack's Linnworks vendor fake (ADR-0020), the router script of `php -S` in the linnworks-fake service.
 *
 * Reads answer from the run's seeded linnworks rows; writes are acknowledged and dropped, except AddInventoryItem,
 * whose items are kept in this container only, so a later read of the new item finds it. Each request except
 * /health appends one JSON line (method, path, query, body, status; never headers) to $FAKE_LOG; the auth call's
 * body, which carries the credentials, is never logged.
 */

final class Fake
{
    public const string AUTH_PATH = '/api/Auth/AuthorizeByApplication';
    // intentional: dotless, so the app's /v2/ host rewrite, which needs a dot after the first label, leaves calls here.
    public const string ORIGIN = 'http://linnworks-fake:8080';
    public const string DEFAULT_LOCATION = '00000000-0000-0000-0000-000000000000';
    public const string CREATED_FILE = '/tmp/created-items.json';
}

function setting(string $name, string $default): string
{
    $value = \getenv($name);

    return \is_string($value) && $value !== '' ? $value : $default;
}

/**
 * @throws PDOException
 */
function db(): PDO
{
    static $pdo;

    if (!$pdo instanceof PDO) {
        $pdo = new PDO(
            \sprintf('pgsql:host=%s;port=%s;dbname=postgres', setting('DB_HOST', 'pgsql'), setting('DB_PORT', '5432')),
            'postgres',
            setting('DB_PASSWORD', ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
        );
    }

    return $pdo;
}

/**
 * @param list<int|string> $args
 *
 * @return list<array<array-key, mixed>>
 *
 * @throws PDOException
 */
function rows(string $sql, array $args = []): array
{
    $stmt = db()->prepare($sql);

    if ($stmt === false) {
        throw new PDOException('prepare failed');
    }

    $stmt->execute($args);
    $out = [];

    foreach ($stmt->fetchAll() as $row) {
        if (\is_array($row)) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Rows whose $column is one of $values, in $order.
 *
 * @param list<string> $values
 *
 * @return list<array<array-key, mixed>>
 *
 * @throws PDOException
 */
function rowsIn(string $table, string $column, array $values, string $order): array
{
    if ($values === []) {
        return [];
    }

    $marks = \implode(', ', \array_fill(0, \count($values), '?'));

    return rows("select * from linnworks.{$table} where {$column} in ({$marks}) order by {$order}", $values);
}

/** @param array<array-key, mixed> $row */
function text(array $row, string $key): string
{
    return optText($row, $key) ?? '';
}

/** @param array<array-key, mixed> $row */
function optText(array $row, string $key): ?string
{
    $value = $row[$key] ?? null;

    return \is_scalar($value) ? (string) $value : null;
}

/** @param array<array-key, mixed> $row */
function whole(array $row, string $key): int
{
    return optWhole($row, $key) ?? 0;
}

/** @param array<array-key, mixed> $row */
function optWhole(array $row, string $key): ?int
{
    $value = $row[$key] ?? null;

    return \is_numeric($value) ? (int) $value : null;
}

/** @param array<array-key, mixed> $row */
function decimal(array $row, string $key): float
{
    return optDecimal($row, $key) ?? 0.0;
}

/** @param array<array-key, mixed> $row */
function optDecimal(array $row, string $key): ?float
{
    $value = $row[$key] ?? null;

    return \is_numeric($value) ? (float) $value : null;
}

/** @param array<array-key, mixed> $row */
function flag(array $row, string $key): bool
{
    return \in_array($row[$key] ?? null, [true, 1, '1', 't', 'true'], true);
}

/**
 * The strings of a decoded JSON list.
 *
 * @return list<string>
 */
function strings(mixed $value): array
{
    return \is_array($value) ? \array_values(\array_map(strval(...), \array_filter($value, is_string(...)))) : [];
}

/**
 * A form body's fields: the `request` JSON wrapper decoded, else each field, JSON-decoded where it holds JSON.
 *
 * @return array<array-key, mixed>
 */
function formFields(string $body): array
{
    \parse_str($body, $fields);
    $request = $fields['request'] ?? null;

    if (\is_string($request)) {
        $decoded = \json_decode($request, true);

        return \is_array($decoded) ? $decoded : [];
    }

    foreach ($fields as $key => $value) {
        $decoded = \is_string($value) ? \json_decode($value, true) : null;
        $fields[$key] = \is_array($decoded) ? $decoded : $value;
    }

    return $fields;
}

/**
 * @return array<array-key, mixed>
 */
function jsonBody(string $body): array
{
    $decoded = \json_decode($body, true);

    return \is_array($decoded) ? $decoded : [];
}

/**
 * Items AddInventoryItem created in this container, keyed by lower-cased StockItemId.
 *
 * @param (callable(array<string, array<array-key, mixed>>): array<string, array<array-key, mixed>>)|null $change
 *
 * @return array<string, array<array-key, mixed>>
 */
function createdItems(?callable $change = null): array
{
    $handle = \fopen(Fake::CREATED_FILE, 'c+');

    if ($handle === false) {
        return [];
    }

    \flock($handle, $change === null ? LOCK_SH : LOCK_EX);
    $decoded = \json_decode((string) \stream_get_contents($handle), true);
    $items = [];

    foreach (\is_array($decoded) ? $decoded : [] as $id => $item) {
        if (\is_string($id) && \is_array($item)) {
            $items[$id] = $item;
        }
    }

    if ($change !== null) {
        $items = $change($items);
        \ftruncate($handle, 0);
        \rewind($handle);
        \fwrite($handle, (string) \json_encode($items));
    }

    \flock($handle, LOCK_UN);
    \fclose($handle);

    return $items;
}

/**
 * A stable positive int for a GUID; the app parses StockItemIntId but stores it nowhere.
 */
function intId(string $guid): int
{
    return \crc32(\mb_strtolower($guid)) & 0x7FFFFFFF;
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 */
function stockLevel(array $row): array
{
    return [
        'Location' => ['StockLocationId' => Fake::DEFAULT_LOCATION, 'StockLocationIntId' => 0, 'LocationName' => 'Default'],
        'StockLevel' => whole($row, 'quantity'),
        'MinimumLevel' => whole($row, 'minimum_level'),
        'InOrders' => whole($row, 'in_order'),
        'Due' => whole($row, 'due'),
        'Available' => whole($row, 'available'),
        'UnitCost' => decimal($row, 'purchase_price'),
        'JIT' => flag($row, 'jit'),
    ];
}

/**
 * One stock_item_suppliers row as a StockItemFull supplier; the app requires the last three non-null there.
 *
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 */
function itemSupplier(array $row): array
{
    return [
        'SupplierID' => text($row, 'supplier_id'),
        'Supplier' => text($row, 'supplier_name'),
        'Code' => optText($row, 'code'),
        'SupplierBarcode' => optText($row, 'supplier_barcode'),
        'PurchasePrice' => decimal($row, 'purchase_price'),
        'IsDefault' => flag($row, 'is_default'),
        'LeadTime' => optWhole($row, 'lead_time'),
        'SupplierCurrency' => optText($row, 'supplier_currency'),
        'MinPrice' => optDecimal($row, 'min_price'),
        'MaxPrice' => optDecimal($row, 'max_price'),
        'AveragePrice' => optDecimal($row, 'average_price'),
        'AverageLeadTime' => decimal($row, 'average_lead_time'),
        'SupplierMinOrderQty' => whole($row, 'supplier_min_order_qty'),
        'SupplierPackSize' => whole($row, 'supplier_pack_size'),
    ];
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 */
function extendedProperty(array $row): array
{
    return [
        'pkRowId' => text($row, 'pk_row_id'),
        'ProperyName' => text($row, 'property_name'),
        'PropertyValue' => text($row, 'property_value'),
        'PropertyType' => text($row, 'property_type'),
    ];
}

/**
 * A stock_items row as a StockItemFull, with its seeded suppliers and extended properties, so a sync of it
 * re-inserts the child rows it deletes.
 *
 * @param array<array-key, mixed> $row
 * @param array<string, list<array<string, mixed>>> $suppliers keyed by lower-cased stock_item_id
 * @param array<string, list<array<string, mixed>>> $properties keyed by lower-cased stock_item_id
 *
 * @return array<string, mixed>
 */
function stockItem(array $row, array $suppliers, array $properties): array
{
    $id = text($row, 'stock_item_id');
    $created = optText($row, 'linnworks_created_at');

    return [
        'StockItemId' => $id,
        'StockItemIntId' => intId($id),
        'ItemNumber' => text($row, 'item_number'),
        'ItemTitle' => text($row, 'item_title'),
        'BarcodeNumber' => text($row, 'barcode'),
        'PurchasePrice' => decimal($row, 'purchase_price'),
        'RetailPrice' => decimal($row, 'retail_price'),
        'TaxRate' => optDecimal($row, 'tax_rate') ?? -1.0,
        'Weight' => decimal($row, 'weight'),
        'Height' => decimal($row, 'height'),
        'Width' => decimal($row, 'width'),
        'Depth' => decimal($row, 'depth'),
        'CategoryId' => optText($row, 'category_id') ?? Fake::DEFAULT_LOCATION,
        'CategoryName' => optText($row, 'category_name') ?? 'Default',
        'IsBatchedStockType' => false,
        'InventoryTrackingType' => 0,
        'IsCompositeParent' => flag($row, 'is_composite'),
        'CreationDate' => $created === null ? null : \date(DATE_ATOM, (int) \strtotime($created)),
        'StockLevels' => [stockLevel($row)],
        'ItemExtendedProperties' => $properties[\mb_strtolower($id)] ?? [],
        'Suppliers' => $suppliers[\mb_strtolower($id)] ?? [],
    ];
}

/**
 * @param list<array<array-key, mixed>> $rows
 * @param callable(array<array-key, mixed>): array<string, mixed> $render
 *
 * @return array<string, list<array<string, mixed>>>
 */
function byStockItem(array $rows, callable $render): array
{
    $out = [];

    foreach ($rows as $row) {
        $out[\mb_strtolower(text($row, 'stock_item_id'))][] = $render($row);
    }

    return $out;
}

/**
 * @param list<array<array-key, mixed>> $rows stock_items rows
 *
 * @return list<array<string, mixed>>
 *
 * @throws PDOException
 */
function stockItems(array $rows): array
{
    $ids = \array_map(static fn(array $row): string => text($row, 'stock_item_id'), $rows);
    $suppliers = byStockItem(rowsIn('stock_item_suppliers', 'stock_item_id', $ids, 'is_default desc, supplier_id'), itemSupplier(...));
    $properties = byStockItem(rowsIn('stock_item_extended_properties', 'stock_item_id', $ids, 'pk_row_id'), extendedProperty(...));

    return \array_map(static fn(array $row): array => stockItem($row, $suppliers, $properties), $rows);
}

/**
 * @param array<array-key, mixed> $fields
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function idsBySku(array $fields): array
{
    $skus = \array_values(\array_filter(strings($fields['SKUS'] ?? null), static fn(string $sku): bool => $sku !== ''));
    $items = [];

    foreach (rowsIn('stock_items', 'item_number', $skus, 'item_number, stock_item_id') as $row) {
        $items[] = ['StockItemId' => text($row, 'stock_item_id'), 'SKU' => text($row, 'item_number')];
    }

    foreach (createdItems() as $item) {
        if (\in_array(text($item, 'ItemNumber'), $skus, true)) {
            $items[] = ['StockItemId' => text($item, 'StockItemId'), 'SKU' => text($item, 'ItemNumber')];
        }
    }

    return [200, ['Items' => $items]];
}

/**
 * @param array<array-key, mixed> $fields
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function itemsByIds(array $fields): array
{
    $ids = strings($fields['StockItemIds'] ?? null);
    $items = stockItems(rowsIn('stock_items', 'stock_item_id', $ids, 'stock_item_id'));
    $created = createdItems();

    foreach ($ids as $id) {
        $item = $created[\mb_strtolower($id)] ?? null;

        if ($item !== null) {
            $items[] = stockItem(['stock_item_id' => text($item, 'StockItemId'), 'item_number' => text($item, 'ItemNumber'), 'item_title' => text($item, 'ItemTitle'), 'category_id' => optText($item, 'CategoryId'), 'purchase_price' => optDecimal($item, 'PurchasePrice'), 'retail_price' => optDecimal($item, 'RetailPrice'), 'tax_rate' => optDecimal($item, 'TaxRate'), 'barcode' => optText($item, 'BarcodeNumber')], [], []);
        }
    }

    return [200, ['StockItemsFullExtended' => $items]];
}

/**
 * One page of every seeded stock item, as a bare list; a page shorter than entriesPerPage ends the app's paging.
 *
 * @param array<array-key, mixed> $fields
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function itemsPage(array $fields): array
{
    $perPage = \max(1, optWhole($fields, 'entriesPerPage') ?? 200);
    $page = \max(1, optWhole($fields, 'pageNumber') ?? 1);

    return [200, stockItems(rows('select * from linnworks.stock_items order by stock_item_id limit ? offset ?', [$perPage, ($page - 1) * $perPage]))];
}

/**
 * A SKU unique to this call that matches no seeded stock item.
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 * @throws RandomException
 */
function newItemNumber(): array
{
    do {
        $sku = 'VF-' . \mb_strtoupper(\bin2hex(\random_bytes(5)));
    } while (rows('select 1 from linnworks.stock_items where item_number = ?', [$sku]) !== []);

    return [200, $sku];
}

/**
 * @param array<array-key, mixed> $fields
 *
 * @return array{int, mixed}
 */
function addItem(array $fields): array
{
    $item = $fields['inventoryItem'] ?? null;
    $id = \is_array($item) ? text($item, 'StockItemId') : '';

    if (!\is_array($item) || $id === '') {
        return [400, ['Message' => 'inventoryItem.StockItemId is required']];
    }

    createdItems(
        /**
         * @param array<string, array<array-key, mixed>> $items
         *
         * @return array<string, array<array-key, mixed>>
         */
        static fn(array $items): array => [...$items, \mb_strtolower($id) => $item],
    );

    return [200, null];
}

/**
 * @param array<array-key, mixed> $fields
 *
 * @return array{int, mixed}
 */
function deleteItems(array $fields): array
{
    $ids = \array_map(strtolower(...), strings($fields['inventoryItemIds'] ?? null));
    createdItems(static fn(array $items): array => \array_diff_key($items, \array_flip($ids)));

    return [200, null];
}

/**
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function suppliers(): array
{
    $out = [];

    foreach (rows('select * from linnworks.suppliers order by pk_supplier_id') as $row) {
        $out[] = [
            'pkSupplierID' => text($row, 'pk_supplier_id'),
            'SupplierName' => text($row, 'supplier_name'),
            'ContactName' => optText($row, 'contact_name'),
            'Address' => optText($row, 'address'),
            'AlternativeAddress' => optText($row, 'alternative_address'),
            'City' => optText($row, 'city'),
            'Region' => optText($row, 'region'),
            'Country' => optText($row, 'country'),
            'PostCode' => optText($row, 'post_code'),
            'TelephoneNumber' => optText($row, 'telephone_number'),
            'SecondaryTelNumber' => optText($row, 'secondary_tel_number'),
            'FaxNumber' => optText($row, 'fax_number'),
            'Email' => optText($row, 'email'),
            'WebPage' => optText($row, 'web_page'),
            'Currency' => optText($row, 'currency'),
        ];
    }

    return [200, $out];
}

/**
 * @param array<array-key, mixed> $fields
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function supplierStats(array $fields): array
{
    $out = [];

    foreach (rowsIn('stock_item_suppliers', 'stock_item_id', strings($fields['inventoryItemIds'] ?? null), 'stock_item_id, supplier_id') as $row) {
        $out[] = [
            'StockItemId' => text($row, 'stock_item_id'),
            'StockItemIntId' => intId(text($row, 'stock_item_id')),
            ...itemSupplier($row),
            'AverageLeadTime' => optDecimal($row, 'average_lead_time'),
            'SupplierMinOrderQty' => optWhole($row, 'supplier_min_order_qty'),
            'SupplierPackSize' => optWhole($row, 'supplier_pack_size'),
        ];
    }

    return [200, $out];
}

/**
 * Acknowledges a write to seeded stock items; one the seed lacks is a 400, as Linnworks answers.
 *
 * @param list<string> $ids
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function seededWrite(array $ids): array
{
    $known = \array_map(static fn(array $row): string => \mb_strtolower(text($row, 'stock_item_id')), rowsIn('stock_items', 'stock_item_id', $ids, 'stock_item_id'));
    $unknown = \array_diff(\array_map(strtolower(...), $ids), $known);

    return $ids !== [] && $unknown === [] ? [200, null] : [400, ['Message' => 'Stock item not found']];
}

/**
 * @param array<array-key, mixed> $fields
 *
 * @return list<string>
 */
function statItemIds(array $fields): array
{
    $stats = $fields['itemSuppliers'] ?? null;

    return \is_array($stats) ? \array_map(static fn(mixed $stat): string => \is_array($stat) ? text($stat, 'StockItemId') : '', \array_values($stats)) : [];
}

/**
 * @return array{int, mixed}
 *
 * @throws PDOException
 * @throws RandomException
 */
function route(string $method, string $path, string $body): array
{
    if ($method === 'POST' && $path === Fake::AUTH_PATH) {
        return [200, ['Token' => 'verify-fake-session', 'Server' => Fake::ORIGIN, 'TTL' => 86400]];
    }

    if ($method === 'GET' && $path === '/api/Inventory/GetNewItemNumber') {
        return newItemNumber();
    }

    if ($method !== 'POST') {
        return [404, ['Message' => 'The verify Linnworks fake does not serve this route']];
    }

    return match ($path) {
        '/api/Inventory/GetStockItemIdsBySKU' => idsBySku(formFields($body)),
        '/api/Stock/GetStockItemsFullByIds' => itemsByIds(formFields($body)),
        '/api/Stock/GetStockItemsFull' => itemsPage(formFields($body)),
        '/api/Inventory/GetSuppliers' => suppliers(),
        '/api/Inventory/GetStockSupplierStatsBulk' => supplierStats(jsonBody($body)),
        '/api/Inventory/AddInventoryItem' => addItem(formFields($body)),
        '/api/Inventory/DeleteInventoryItems' => deleteItems(formFields($body)),
        '/api/Inventory/UpdateStockSupplierStat' => seededWrite(statItemIds(formFields($body))),
        '/api/Inventory/UpdateInventoryItemLocationField' => seededWrite([text(formFields($body), 'inventoryItemId')]),
        '/api/Inventory/CreateStockSupplierStat',
        '/api/Inventory/CreateInventoryItemExtendedProperties',
        '/api/Inventory/AddImageToInventoryItem' => [200, null],
        // intentional: 404, not 5xx, so the app's transport fails fast instead of retrying an unfaked route.
        default => [404, ['Message' => 'The verify Linnworks fake does not serve this route']],
    };
}

$requestMethod = \is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$requestUri = \is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$requestPath = (string) \parse_url($requestUri, PHP_URL_PATH);

if ($requestPath === '/health') {
    echo 'ok';

    return true;
}

$queryString = \is_string($_SERVER['QUERY_STRING'] ?? null) ? $_SERVER['QUERY_STRING'] : '';
$requestBody = (string) \file_get_contents('php://input');

try {
    [$status, $payload] = route($requestMethod, $requestPath, $requestBody);
} catch (PDOException|RandomException $e) { // @ignoreException
    [$status, $payload] = [500, ['Message' => 'fake database error: ' . $e->getMessage()]];
}

\http_response_code($status);
\header('Content-Type: application/json');
echo \json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

\file_put_contents(
    setting('FAKE_LOG', '/logs/requests.log'),
    \json_encode([
        'method' => $requestMethod,
        'path' => $requestPath,
        'query' => $queryString,
        'body' => $requestPath === Fake::AUTH_PATH ? '' : $requestBody,
        'status' => $status,
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL,
    FILE_APPEND | LOCK_EX,
);

return true;
