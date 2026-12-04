<?php

declare(strict_types=1);

namespace Verify\ShopwiredFake;

use PDO;
use PDOException;

/**
 * The verify stack's ShopWired vendor fake (ADR-0020), the router script of `php -S` in the shopwired-fake service.
 *
 * Stateless: GETs answer from the run's seeded rows, writes are acknowledged and dropped. Each request except /health
 * appends one JSON line (method, path, query, body, status; never headers) to $FAKE_LOG.
 */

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
 * @return array<array-key, mixed>|null
 *
 * @throws PDOException
 */
function firstRow(string $sql, int $id): ?array
{
    return rows($sql, [$id])[0] ?? null;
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
 * A jsonb column, or a nested array already decoded.
 *
 * @param array<array-key, mixed> $row
 *
 * @return array<array-key, mixed>|null
 */
function optJson(array $row, string $key): ?array
{
    $value = $row[$key] ?? null;
    $decoded = \is_string($value) ? \json_decode($value, true) : $value;

    return \is_array($decoded) ? $decoded : null;
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<array-key, mixed>
 */
function jsonColumn(array $row, string $key): array
{
    return optJson($row, $key) ?? [];
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return list<array<array-key, mixed>>
 */
function jsonRows(array $row, string $key): array
{
    return \array_values(\array_filter(jsonColumn($row, $key), is_array(...)));
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 *
 * @throws PDOException
 */
function category(array $row, bool $withParents): array
{
    $imageUrl = optText($row, 'image_url');
    $out = [
        'id' => whole($row, 'external_id'),
        'createdAt' => text($row, 'shopwired_created_at'),
        'title' => text($row, 'title'),
        'description' => optText($row, 'description'),
        'description2' => optText($row, 'description2'),
        'slug' => text($row, 'slug'),
        'url' => text($row, 'url'),
        'active' => flag($row, 'active'),
        'featured' => flag($row, 'featured'),
        'tradeOnly' => flag($row, 'trade_only'),
        'sortOrder' => whole($row, 'sort_order'),
        'metaTitle' => optText($row, 'meta_title'),
        'metaKeywords' => optText($row, 'meta_keywords'),
        'metaDescription' => optText($row, 'meta_description'),
        'metaNoIndex' => flag($row, 'meta_no_index'),
        'image' => $imageUrl === null ? null : ['url' => $imageUrl],
        'customFields' => jsonColumn($row, 'custom_fields'),
    ];

    if ($withParents) {
        $out['parents'] = parents($row);
    }

    return $out;
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return list<array<string, mixed>>
 *
 * @throws PDOException
 */
function parents(array $row): array
{
    $parents = [];

    foreach (jsonColumn($row, 'parent_ids') as $parentId) {
        $parent = \is_numeric($parentId) ? firstRow('select * from shopwired.categories where external_id = ?', (int) $parentId) : null;

        if ($parent !== null) {
            $parents[] = category($parent, false);
        }
    }

    return $parents;
}

/**
 * @param array<array-key, mixed> $option
 *
 * @return array<string, mixed>
 */
function variationValue(array $option): array
{
    return [
        'id' => whole($option, 'value_id'),
        'name' => text($option, 'value_name'),
        'option' => ['id' => whole($option, 'option_id'), 'name' => text($option, 'option_name')],
    ];
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 */
function variation(array $row): array
{
    return [
        'id' => whole($row, 'external_id'),
        'sku' => optText($row, 'sku'),
        'price' => optDecimal($row, 'price'),
        'costPrice' => optDecimal($row, 'cost_price'),
        'salePrice' => optDecimal($row, 'sale_price'),
        'weight' => optDecimal($row, 'weight'),
        'stock' => whole($row, 'stock'),
        'gtin' => optText($row, 'gtin'),
        'mpn' => optText($row, 'mpn'),
        'image' => optWhole($row, 'image_index'),
        'values' => \array_map(variationValue(...), jsonRows($row, 'options')),
    ];
}

/**
 * @param array<array-key, mixed> $image
 *
 * @return array<string, mixed>
 */
function image(array $image): array
{
    return [
        'id' => whole($image, 'id'),
        'url' => text($image, 'url'),
        'description' => optText($image, 'description'),
        'sortOrder' => whole($image, 'sort_order'),
    ];
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 *
 * @throws PDOException
 */
function product(array $row): array
{
    $variations = rows('select * from shopwired.product_variations where product_external_id = ? order by external_id', [whole($row, 'external_id')]);

    return [
        'id' => whole($row, 'external_id'),
        'sku' => optText($row, 'sku'),
        'gtin' => optText($row, 'gtin'),
        'title' => text($row, 'title'),
        'description' => optText($row, 'description'),
        'slug' => text($row, 'slug'),
        'url' => text($row, 'url'),
        'price' => optDecimal($row, 'price') ?? 0.0,
        'costPrice' => optDecimal($row, 'cost_price'),
        'salePrice' => optDecimal($row, 'sale_price'),
        'comparePrice' => optDecimal($row, 'compare_price'),
        'stock' => whole($row, 'stock'),
        'sortOrder' => optWhole($row, 'sort_order'),
        'active' => flag($row, 'is_active'),
        'vatExclusive' => flag($row, 'vat_exclusive'),
        'vatRelief' => flag($row, 'vat_relief'),
        'weight' => optDecimal($row, 'weight'),
        'metaTitle' => optText($row, 'meta_title'),
        'metaDescription' => optText($row, 'meta_description'),
        'createdAt' => text($row, 'shopwired_created_at'),
        'updatedAt' => text($row, 'shopwired_updated_at'),
        'variations' => \array_map(variation(...), $variations),
        'images' => \array_map(image(...), jsonRows($row, 'images')),
        'categories' => \array_map(static fn(float|int|string $id): array => ['id' => (int) $id], \array_values(\array_filter(jsonColumn($row, 'category_ids'), is_numeric(...)))),
        'filters' => jsonColumn($row, 'filters'),
        'customFields' => jsonColumn($row, 'custom_fields'),
    ];
}

/**
 * @param array<array-key, mixed> $row
 *
 * @return array<string, mixed>
 */
function customField(array $row): array
{
    return [
        'id' => whole($row, 'external_id'),
        'name' => text($row, 'name'),
        'type' => text($row, 'type'),
        'itemType' => text($row, 'item_type'),
        'label' => optText($row, 'label'),
        'sortOrder' => optWhole($row, 'sort_order'),
        'allowedValues' => optJson($row, 'allowed_values'),
    ];
}

/**
 * @param array<array-key, mixed> $query
 *
 * @return list<int|string>
 */
function page(array $query): array
{
    return [\max(1, optWhole($query, 'count') ?? 50), \max(0, optWhole($query, 'offset') ?? 0)];
}

/**
 * GET renders the seeded row; PUT acknowledges and keeps nothing; an id the seed lacks is a 404.
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function single(string $method, string $table, int $id): array
{
    $row = firstRow("select * from shopwired.{$table} where external_id = ?", $id);

    if ($row === null) {
        return [404, ['message' => 'Not found']];
    }

    if ($method === 'PUT') {
        return [200, ['id' => $id]];
    }

    if ($method !== 'GET') {
        return [405, ['message' => 'Method not allowed']];
    }

    return [200, $table === 'products' ? product($row) : category($row, true)];
}

/**
 * PUT acknowledges a seeded variation of that product and keeps nothing; anything else is a 404 or 405.
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function variationWrite(string $method, int $productId, int $variationId): array
{
    if ($method !== 'PUT') {
        return [405, ['message' => 'Method not allowed']];
    }

    $known = rows('select 1 from shopwired.product_variations where product_external_id = ? and external_id = ?', [$productId, $variationId]) !== [];

    return $known ? [200, ['id' => $variationId]] : [404, ['message' => 'Not found']];
}

/**
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function prices(string $body): array
{
    $decoded = \json_decode($body, true);
    $items = \is_array($decoded) && \is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
    $out = [];

    foreach (\array_filter($items, is_array(...)) as $item) {
        $sku = text($item, 'sku');
        $known = rows('select 1 from shopwired.products where sku = ? union select 1 from shopwired.product_variations where sku = ?', [$sku, $sku]) !== [];
        $out[] = ['sku' => $sku, 'updated' => $known];
    }

    return [200, $out];
}

/**
 * @param array<array-key, mixed> $query
 *
 * @return array{int, mixed}|null
 *
 * @throws PDOException
 */
function listRoute(string $route, array $query): ?array
{
    if ($route === '/products/count') {
        return [200, ['count' => whole(rows('select count(*) as count from shopwired.products')[0] ?? [], 'count')]];
    }

    $table = match ($route) {
        '/products' => 'products',
        '/categories' => 'categories',
        '/custom-fields' => 'custom_field_definitions',
        default => null,
    };

    if ($table === null) {
        return null;
    }

    $out = [];

    foreach (rows("select * from shopwired.{$table} order by external_id limit ? offset ?", page($query)) as $row) {
        $out[] = match ($table) {
            'products' => product($row),
            'categories' => category($row, true),
            default => customField($row),
        };
    }

    return [200, $out];
}

/**
 * @param array<array-key, mixed> $query
 *
 * @return array{int, mixed}
 *
 * @throws PDOException
 */
function route(string $method, string $path, array $query, string $body): array
{
    $route = (string) \preg_replace('#^/v1#', '', $path);

    if (\preg_match('#^/products/(\d+)$#', $route, $match) === 1) {
        return single($method, 'products', (int) $match[1]);
    }

    if (\preg_match('#^/products/(\d+)/variations/(\d+)$#', $route, $match) === 1) {
        return variationWrite($method, (int) $match[1], (int) $match[2]);
    }

    if (\preg_match('#^/categories/(\d+)$#', $route, $match) === 1) {
        return single($method, 'categories', (int) $match[1]);
    }

    if ($method === 'POST' && $route === '/products/prices') {
        return prices($body);
    }

    // intentional: 404, not 5xx, so the app's transport fails fast instead of retrying an unfaked route.
    return ($method === 'GET' ? listRoute($route, $query) : null) ?? [404, ['message' => 'The verify ShopWired fake does not serve this route']];
}

$requestMethod = \is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$requestUri = \is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$requestPath = (string) \parse_url($requestUri, PHP_URL_PATH);

if ($requestPath === '/health') {
    echo 'ok';

    return true;
}

$queryString = \is_string($_SERVER['QUERY_STRING'] ?? null) ? $_SERVER['QUERY_STRING'] : '';
\parse_str($queryString, $queryParams);
$requestBody = (string) \file_get_contents('php://input');

try {
    [$status, $payload] = route($requestMethod, $requestPath, $queryParams, $requestBody);
} catch (PDOException $e) { // @ignoreException
    [$status, $payload] = [500, ['message' => 'fake database error: ' . $e->getMessage()]];
}

\http_response_code($status);
\header('Content-Type: application/json');
echo \json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

\file_put_contents(
    setting('FAKE_LOG', '/logs/requests.log'),
    \json_encode(['method' => $requestMethod, 'path' => $requestPath, 'query' => $queryString, 'body' => $requestBody, 'status' => $status], JSON_UNESCAPED_SLASHES) . PHP_EOL,
    FILE_APPEND | LOCK_EX,
);

return true;
