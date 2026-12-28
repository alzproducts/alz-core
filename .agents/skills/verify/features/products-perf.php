<?php

declare(strict_types=1);

use App\Application\Catalog\Commands\CostPriceChangeCommand;
use App\Application\Contracts\Linnworks\StockItemRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Repositories\EloquentCostPriceChangeLogRepository;
use App\Infrastructure\Catalog\Repositories\ProductPopularityRankingSnapshotRepository;
use App\Infrastructure\Catalog\Repositories\SkuPopularityRankingSnapshotRepository;
use App\Infrastructure\Linnworks\Models\StockItemModel;
use App\Infrastructure\Linnworks\Repositories\EloquentStockItemSupplierRepository;
use App\Infrastructure\Shopwired\Models\CategoryModel;
use App\Infrastructure\Shopwired\Repositories\EloquentCategoryRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentProductRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentProductStockRepository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\MultipleColumnsSelectedException;

/** The harness's fixed settings, its background writers and the timed writer runs. */
final class ProductsPerf
{
    public const string MEASURED_PATH = '/api/products';

    public const int LOG_FLUSH_SECONDS = 3;

    /** @var array<string, array{float|null, float}> */
    public const array WRITERS = [
        'product_webhook_upsert' => [2.0, 1.0],
        'stock_mirror' => [30.0, 5.0],
        'cost_price_update' => [60.0, 10.0],
        'supplier_sync' => [60.0, 40.0],
        'category_webhook' => [300.0, 15.0],
        'daily_sync_variation_replace' => [null, 60.0],
        'popularity_snapshot' => [null, 90.0],
    ];

    /** @var list<string> */
    public const array MIX = [
        'dashboard', 'default_page', 'dashboard', 'page_2', 'dashboard', 'filtered', 'dashboard', 'dashboard',
        'sorted', 'dashboard', 'default_page', 'dashboard', 'searched', 'dashboard', 'dashboard', 'dashboard',
        'dashboard', 'dashboard', 'dashboard', 'dashboard',
    ];

    private int $writes = 0;

    /** @var list<float> */
    private array $writeMs = [];

    public function __construct(
        private readonly ?float $interval = null,
        private readonly float $delay = 0.0,
        private readonly string $stopFile = '',
        private readonly float $deadline = 0.0,
    ) {}

    /**
     * Boots the app and runs one background writer on its schedule until the stop file or the deadline.
     *
     * @return string|null what stopped the writer early, if anything did
     *
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws ModelNotFoundException
     * @throws MultipleColumnsSelectedException
     * @throws RecordNotFoundException
     */
    public function write(string $kind): ?string
    {
        return rescue(
            function () use ($kind): null {
                $this->runWriter($kind, bootApp());

                return null;
            },
            static fn(Throwable $e): string => $e::class . ': ' . $e->getMessage(),
            report: false,
        );
    }

    /** @return array{kind: string, writes: int, write_ms: list<float>, error: string|null} */
    public function writerResult(string $kind, ?string $error): array
    {
        return ['kind' => $kind, 'writes' => $this->writes, 'write_ms' => $this->writeMs, 'error' => $error];
    }

    /**
     * @return array{measured_at: string, runs: int, writers: array<string, array{runs_ms: list<float>, median_ms: float|null}>}
     *
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws RecordNotFoundException
     */
    public function timeWriters(Application $app, int $runs): array
    {
        $products = $app->make(EloquentProductRepository::class);
        $catalogue = $this->loadCatalogue($products);
        $stock = $app->make(EloquentProductStockRepository::class);
        [$original, $bumped] = $this->stockLevels($stock);
        $flip = false;
        $measuredAt = gmdate('c');

        return ['measured_at' => $measuredAt, 'runs' => $runs, 'writers' => [
            'variation_replace' => $this->timeRuns('variation_replace', $runs, function () use ($products, $catalogue): void {
                $this->saveCatalogue($products, $catalogue);
            }),
            'stock_mirror' => $this->timeRuns('stock_mirror', $runs, static function () use ($stock, $original, $bumped, &$flip): void {
                $flip = !$flip;
                $stock->updateStockLevels($flip ? $bumped : $original);
            }),
        ]];
    }

    /**
     * @param Closure(): void $write
     *
     * @return array{runs_ms: list<float>, median_ms: float|null}
     *
     * @param-immediately-invoked-callable $write
     */
    private function timeRuns(string $name, int $runs, Closure $write): array
    {
        $durations = [];
        for ($run = 1; $run <= $runs; ++$run) {
            $startedAt = nowMs();
            $write();
            $duration = round(nowMs() - $startedAt, 1);
            $durations[] = $duration;
            fwrite(STDOUT, "{$name} run {$run}: {$duration} ms\n");
        }

        return ['runs_ms' => $durations, 'median_ms' => percentile($durations, 50)];
    }

    /**
     * @param Closure(): void $write
     *
     * @param-immediately-invoked-callable $write
     */
    private function drive(Closure $write): void
    {
        $nextAt = microtime(true) + $this->delay;
        while (!is_file($this->stopFile) && microtime(true) < $this->deadline) {
            if (microtime(true) >= $nextAt) {
                $startedAt = nowMs();
                $write();
                $this->writeMs[] = round(nowMs() - $startedAt, 1);
                ++$this->writes;
                $nextAt = $this->interval === null ? INF : $nextAt + $this->interval;
            }
            usleep(200_000);
        }
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws ModelNotFoundException
     * @throws MultipleColumnsSelectedException
     * @throws RecordNotFoundException
     */
    private function runWriter(string $kind, Application $app): void
    {
        match ($kind) {
            'product_webhook_upsert' => $this->driveWebhookUpserts($app),
            'stock_mirror' => $this->driveStockMirror($app),
            'cost_price_update' => $this->driveCostPriceUpdates($app),
            'supplier_sync' => $this->driveSupplierSync($app),
            'category_webhook' => $this->driveCategoryWebhook($app),
            'daily_sync_variation_replace' => $this->driveVariationReplace($app),
            'popularity_snapshot' => $this->drivePopularitySnapshot($app),
            default => fail("unknown writer: {$kind}", 64),
        };
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws RecordNotFoundException
     */
    private function driveWebhookUpserts(Application $app): void
    {
        $products = $app->make(EloquentProductRepository::class);
        $ids = $products->getAllExternalIds();
        sort($ids);
        $next = 0;

        $this->drive(static function () use ($products, $ids, &$next): void {
            $id = $ids[$next++ % count($ids)] ?? fail('product_webhook_upsert: no product to upsert');
            $products->saveFromWebhook($products->getProduct(IntId::from($id)), ['variations']);
        });
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function driveSupplierSync(Application $app): void
    {
        $repository = $app->make(StockItemRepositoryInterface::class);
        $pages = array_chunk(array_map(
            static fn(mixed $row): string => $row instanceof stdClass && is_string($row->id) ? $row->id : fail('supplier_sync: a stock item has no string id'),
            db($app)->select('SELECT id FROM linnworks.stock_items ORDER BY stock_item_id'),
        ), 200);
        $next = 0;

        $this->drive(static function () use ($repository, $pages, &$next): void {
            $page = $pages[$next++ % count($pages)] ?? fail('supplier_sync: no page of stock items');
            $repository->saveMany(array_values(StockItemModel::query()
                ->with(['suppliers', 'extendedProperties'])->findMany($page)->sortBy('stock_item_id')
                ->map(static fn(StockItemModel $model): StockItemFull => $model->toDomain())->all()));
        });
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws ModelNotFoundException
     * @throws MultipleColumnsSelectedException
     */
    private function driveCategoryWebhook(Application $app): void
    {
        $categories = $app->make(EloquentCategoryRepository::class);
        $id = db($app)->scalar('SELECT external_id FROM shopwired.categories ORDER BY external_id LIMIT 1');

        $this->drive(static function () use ($categories, $id): void {
            $categories->saveFromWebhook(CategoryModel::query()->where('external_id', $id)->firstOrFail()->toDomain());
        });
    }

    /**
     * @return list<Product>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws RecordNotFoundException
     */
    private function loadCatalogue(EloquentProductRepository $products): array
    {
        $ids = $products->getAllExternalIds();
        sort($ids);

        return array_map(static fn(int $id): Product => $products->getProduct(IntId::from($id)), $ids);
    }

    /**
     * @param list<Product> $catalogue
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function saveCatalogue(EloquentProductRepository $products, array $catalogue): void
    {
        foreach ($catalogue as $product) {
            $products->save($product);
        }
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws RecordNotFoundException
     */
    private function driveVariationReplace(Application $app): void
    {
        $products = $app->make(EloquentProductRepository::class);

        $this->drive(function () use ($products): void {
            $this->saveCatalogue($products, $this->loadCatalogue($products));
        });
    }

    /**
     * @return array{list<ItemStockLevel>, list<ItemStockLevel>} the levels as they are, and each one higher
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function stockLevels(EloquentProductStockRepository $stock): array
    {
        $original = $stock->getAllStockLevelsFlooredAtZero();

        return [$original, array_map(static fn(ItemStockLevel $l): ItemStockLevel => new ItemStockLevel($l->sku, $l->quantity + 1), $original)];
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function driveStockMirror(Application $app): void
    {
        $stock = $app->make(EloquentProductStockRepository::class);
        [$original, $bumped] = $this->stockLevels($stock);
        $flip = false;

        $this->drive(static function () use ($stock, $original, $bumped, &$flip): void {
            $flip = !$flip;
            $stock->updateStockLevels($flip ? $bumped : $original);
        });
    }

    /** @return array{sku: string, supplier_id: string, supplier_name: string, purchase_price: float} */
    private function supplierPrice(mixed $row): array
    {
        if (
            !$row instanceof stdClass
            || !is_string($row->sku)
            || !is_string($row->supplier_id)
            || !is_string($row->supplier_name)
            || !is_float($row->purchase_price)
        ) {
            fail('cost_price_update: unexpected column types in the supplier sample');
        }

        return ['sku' => $row->sku, 'supplier_id' => $row->supplier_id, 'supplier_name' => $row->supplier_name, 'purchase_price' => $row->purchase_price];
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function driveCostPriceUpdates(Application $app): void
    {
        $suppliers = $app->make(EloquentStockItemSupplierRepository::class);
        $changeLog = $app->make(EloquentCostPriceChangeLogRepository::class);
        $sample = array_map($this->supplierPrice(...), array_values(db($app)->select(<<<'SQL'
            SELECT si.item_number AS sku, s.supplier_id, s.supplier_name, s.purchase_price::float8 AS purchase_price
            FROM linnworks.stock_item_suppliers AS s JOIN linnworks.stock_items AS si ON si.stock_item_id = s.stock_item_id
            WHERE s.is_default AND s.purchase_price IS NOT NULL AND si.item_number IS NOT NULL
              AND s.supplier_name = (SELECT supplier_name FROM linnworks.stock_item_suppliers WHERE is_default AND purchase_price IS NOT NULL
                                     GROUP BY supplier_name ORDER BY count(*) DESC, supplier_name LIMIT 1)
            ORDER BY si.item_number LIMIT 25
            SQL)));
        if ($sample === []) {
            fail('cost_price_update: the seed has no default supplier with a purchase price');
        }
        $flip = false;

        $this->drive(static function () use ($suppliers, $changeLog, $sample, &$flip): void {
            $flip = !$flip;
            $prices = [];
            $changes = [];
            foreach ($sample as $row) {
                $old = $flip ? $row['purchase_price'] : round($row['purchase_price'] + 0.01, 4);
                $new = $flip ? round($row['purchase_price'] + 0.01, 4) : $row['purchase_price'];
                $prices[$row['sku']] = $new;
                $changes[] = new CostPriceChangeCommand(
                    sku: Sku::fromTrusted($row['sku']),
                    supplierId: new Guid($row['supplier_id']),
                    supplierName: $row['supplier_name'],
                    oldPrice: Money::exclusive($old),
                    newPrice: Money::exclusive($new),
                );
            }
            $suppliers->bulkUpdatePurchasePrices($sample[0]['supplier_name'], $prices);
            $changeLog->record($changes);
        });
    }

    /**
     * @throws BindingResolutionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MultipleColumnsSelectedException
     */
    private function drivePopularitySnapshot(Application $app): void
    {
        $this->drive(static function () use ($app): void {
            $today = db($app)->scalar('SELECT (SELECT count(*) FROM catalog.product_popularity_snapshots WHERE snapshot_date = CURRENT_DATE) + (SELECT count(*) FROM catalog.sku_popularity_snapshots WHERE snapshot_date = CURRENT_DATE)');
            if (!is_numeric($today)) {
                fail('popularity_snapshot: the snapshot count is not a number');
            }
            if ((int) $today > 0) {
                fwrite(STDOUT, "popularity_snapshot skipped: snapshots dated today already exist\n");

                return;
            }
            $app->make(ProductPopularityRankingSnapshotRepository::class)->writeSnapshotForToday();
            $app->make(SkuPopularityRankingSnapshotRepository::class)->writeSnapshotForToday();
        });
    }
}

function fail(string $message, int $code = 1): never
{
    fwrite(STDERR, "products-perf.php: {$message}\n");
    exit($code);
}

/**
 * @param list<string> $arguments
 *
 * @return array<string, string>
 */
function options(array $arguments): array
{
    $out = [];
    foreach (array_chunk($arguments, 2) as $pair) {
        $flag = $pair[0];
        $value = $pair[1] ?? null;
        if (!str_starts_with($flag, '--') || $value === null) {
            fail("bad argument: {$flag}", 64);
        }
        $out[mb_substr($flag, 2)] = $value;
    }

    return $out;
}

/** @param array<string, string> $options */
function opt(array $options, string $key): string
{
    return $options[$key] ?? fail("missing --{$key}", 64);
}

/**
 * @param array<string, mixed> $data
 *
 * @throws JsonException
 */
function writeJson(string $path, array $data): void
{
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
}

function nowMs(): float
{
    return hrtime(true) / 1e6;
}

/** @param list<float> $values */
function percentile(array $values, float $percent): ?float
{
    if ($values === []) {
        return null;
    }
    sort($values);
    $rank = (int) ceil($percent / 100 * count($values));

    return $values[max($rank, 1) - 1] ?? fail("no percentile {$percent}");
}

function uninstrumented(): bool
{
    $xdebug = function_exists('xdebug_info') && xdebug_info('mode') !== [];

    return !$xdebug && !filter_var(ini_get('pcov.enabled'), FILTER_VALIDATE_BOOL);
}

function loadVendor(): void
{
    if (!uninstrumented()) {
        fail('xdebug or pcov is active; timings would measure the instrumentation (the runtime image should ship neither)');
    }
    require getcwd() . '/vendor/autoload.php';
}

/** @throws BindingResolutionException */
function bootApp(): Application
{
    $app = require getcwd() . '/bootstrap/app.php';
    if (!$app instanceof Application) {
        fail('bootstrap/app.php did not return the application; run this from the app root');
    }
    $app->make(Kernel::class)->bootstrap();

    return $app;
}

/** @throws BindingResolutionException */
function boot(): Application
{
    loadVendor();

    return bootApp();
}

/** @throws BindingResolutionException */
function db(Application $app): Connection
{
    return $app->make('db')->connection();
}

/**
 * @param array<string, string> $o
 *
 * @throws BindingResolutionException
 * @throws JsonException
 * @throws MultipleColumnsSelectedException
 */
function cmdShapes(array $o): void
{
    $app = boot();
    $category = db($app)->scalar(<<<'SQL'
        SELECT c.value::bigint FROM shopwired.products AS p, jsonb_array_elements_text(p.category_ids) AS c(value)
        WHERE p.is_active GROUP BY 1 ORDER BY count(*) DESC, 1 LIMIT 1
        SQL);
    $word = db($app)->scalar(<<<'SQL'
        SELECT lower(w) FROM shopwired.products AS p, regexp_split_to_table(p.title, '[^[:alpha:]]+') AS w
        WHERE p.is_active AND length(w) >= 6 GROUP BY 1 ORDER BY count(*) DESC, 1 LIMIT 1
        SQL);
    if ((!is_int($category) && !is_string($category)) || !is_string($word)) {
        fail('the seed has no active product with a category and a 6-letter title word');
    }
    writeJson(opt($o, 'out'), [
        'dashboard' => '/api/products?per_page=1000&page=1&include=stock',
        'default_page' => '/api/products',
        'page_2' => '/api/products?per_page=500&page=2',
        'filtered' => '/api/products?category_id=' . $category,
        'sorted' => '/api/products?sort_by=price&sort_direction=desc',
        'searched' => '/api/products?search=' . rawurlencode($word),
    ]);
}

/**
 * @param array<string, string> $o
 *
 * @throws BindingResolutionException
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws ExternalServiceUnavailableException
 * @throws InvalidCustomFieldValueException
 * @throws JsonException
 * @throws MissingRequiredDataException
 * @throws ModelNotFoundException
 * @throws MultipleColumnsSelectedException
 * @throws RecordNotFoundException
 */
function cmdWriter(array $o): void
{
    $kind = opt($o, 'kind');
    [$interval, $delay] = ProductsPerf::WRITERS[$kind] ?? fail("unknown writer: {$kind}", 64);
    $stopFile = opt($o, 'stop-file');
    $deadline = (float) opt($o, 'deadline');
    $delay += (float) ($o['once-offset'] ?? 0) * ($interval === null ? 1 : 0);
    $perf = new ProductsPerf($interval, $delay, $stopFile, $deadline);
    loadVendor();
    $error = $perf->write($kind);
    writeJson(opt($o, 'result'), $perf->writerResult($kind, $error));
    exit($error === null ? 0 : 1);
}

function logOffset(string $log): int
{
    clearstatcache(true, $log);

    return is_file($log) ? (int) filesize($log) : 0;
}

/** @return list{list<float>, array<int|string, int>} the durations in ms, and the line count per status */
function logDurations(string $log, int $from, int $to): array
{
    $chunk = (string) file_get_contents($log, false, null, $from, max($to - $from, 0));
    $durations = [];
    $statuses = [];
    foreach (explode("\n", (string) preg_replace('/\e\[[0-9;]*m/', '', $chunk)) as $line) {
        if (preg_match('#^\s*(\d{3})\s+GET\s+(/\S*)\s.*?(\d+(?:\.\d+)?)\s*ms\s*$#', $line, $m) === 1 && $m[2] === ProductsPerf::MEASURED_PATH) {
            $durations[] = (float) $m[3];
            $statuses[$m[1]] = ($statuses[$m[1]] ?? 0) + 1;
        }
    }

    return [$durations, $statuses];
}

function curlHandle(string $url, string $secret): CurlHandle
{
    $h = curl_init($url);
    if ($h === false) {
        fail("could not open a request to {$url}");
    }
    curl_setopt_array($h, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Local-Bypass: ' . $secret],
    ]);

    return $h;
}

/**
 * @param list<string> $uris
 *
 * @return list<int> the status of each response, 0 where none arrived
 */
function sendPaced(string $base, array $uris, float $rate, string $secret): array
{
    $multi = curl_multi_init();
    $discard = fopen('/dev/null', 'w');
    if ($discard === false) {
        fail('could not open /dev/null');
    }
    $handles = [];
    $startedAt = microtime(true);
    foreach ($uris as $i => $uri) {
        $h = curlHandle($base . $uri, $secret);
        // intentional: handles live until the last response, so kept bodies would exhaust PHP's memory limit.
        curl_setopt($h, CURLOPT_FILE, $discard);
        curl_multi_add_handle($multi, $h);
        $handles[$i] = $h;
        $due = $startedAt + (($i + 1) / $rate);
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.002);
        } while (microtime(true) < $due);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.05);
        if (!is_int($running)) {
            fail('curl did not report how many requests are still running');
        }
    } while ($running > 0);
    $statuses = [];
    foreach ($handles as $h) {
        $statuses[] = curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        curl_multi_remove_handle($multi, $h);
    }

    return $statuses;
}

/**
 * @return array<int|string, string> each shape's URI by name
 *
 * @throws JsonException
 */
function readShapes(string $path): array
{
    $decoded = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        fail("{$path} does not hold the request shapes");
    }
    $shapes = [];
    foreach ($decoded as $name => $uri) {
        $shapes[$name] = is_string($uri) ? $uri : fail("{$path} holds a shape that is not a URI");
    }

    return $shapes;
}

/** @param array<int|string, string> $shapes */
function probeShapes(string $base, array $shapes, string $secret): void
{
    foreach ($shapes as $name => $uri) {
        $h = curlHandle($base . $uri, $secret);
        $body = json_decode((string) curl_exec($h), true);
        $status = curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        $rows = is_array($body) ? $body['data'] ?? null : null;
        if ($status !== 200 || !is_array($rows) || $rows === []) {
            fail("probe {$name} ({$uri}) returned status {$status} with no rows; the mix needs every shape to return rows");
        }
    }
    fwrite(STDOUT, "probe ok: every shape returns rows\n");
}

/**
 * @param array<int|string, string> $shapes
 *
 * @return list<string> the URIs of requests $from to $to of the repeating mix
 */
function mixUris(array $shapes, int $from, int $to): array
{
    $uris = [];
    foreach (range($from, $to) as $i) {
        $name = ProductsPerf::MIX[$i % count(ProductsPerf::MIX)] ?? fail("the mix has no request {$i}");
        $uris[] = $shapes[$name] ?? fail("the shapes file has no {$name} shape");
    }

    return $uris;
}

/**
 * @param array<string, string> $o
 *
 * @throws JsonException
 */
function cmdLoad(array $o): void
{
    $secret = getenv('VERIFY_BENCH_BYPASS');
    if (in_array($secret, [false, '', '0'], true)) {
        fail('VERIFY_BENCH_BYPASS is not set', 64);
    }
    $base = 'http://127.0.0.1:' . opt($o, 'port');
    $shapes = readShapes(opt($o, 'shapes'));
    $log = opt($o, 'log');
    $warmup = (int) opt($o, 'warmup');
    $requests = (int) opt($o, 'requests');
    $rate = (float) opt($o, 'rate');
    if ($requests < 1 || $rate <= 0) {
        fail('--requests and --rate must be positive', 64);
    }

    probeShapes($base, $shapes, $secret);

    sendPaced($base, mixUris($shapes, 0, max($warmup - 1, 0)), $rate, $secret);
    // intentional: Octane logs a request after sending its response, so the last warm-up line can still be pending.
    sleep(ProductsPerf::LOG_FLUSH_SECONDS);
    $from = logOffset($log);
    fwrite(STDOUT, "warm-up done ({$warmup}); measuring {$requests}\n");
    $measuredAt = gmdate('c');
    $statuses = sendPaced($base, mixUris($shapes, $warmup, $warmup + $requests - 1), $rate, $secret);
    sleep(ProductsPerf::LOG_FLUSH_SECONDS);
    [$durations, $serverStatuses] = logDurations($log, $from, logOffset($log));

    $mix = array_count_values(ProductsPerf::MIX);
    writeJson(opt($o, 'result'), [
        'measured_at' => $measuredAt,
        'requests_sent' => $requests,
        'warmup' => $warmup,
        'rate_per_second' => $rate,
        'server_lines' => count($durations),
        'server_statuses' => $serverStatuses,
        // intentional: an object even when the only key is 0, which json_encode would otherwise emit as a list.
        'client_statuses' => json_decode(json_encode(array_count_values($statuses), JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR),
        'client_transport_failures' => count(array_filter($statuses, static fn(int $s): bool => $s === 0)),
        'p50_ms' => percentile($durations, 50),
        'p95_ms' => percentile($durations, 95),
        'p99_ms' => percentile($durations, 99),
        'max_ms' => $durations === [] ? null : max($durations),
        'mix_percent' => array_map(static fn(int $n): int => intdiv($n * 100, count(ProductsPerf::MIX)), $mix),
        'shapes' => $shapes,
    ]);
}

/**
 * @param array<string, string> $o
 *
 * @throws BindingResolutionException
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws ExternalServiceUnavailableException
 * @throws InvalidCustomFieldValueException
 * @throws JsonException
 * @throws MissingRequiredDataException
 * @throws RecordNotFoundException
 */
function cmdTimeWriters(array $o): void
{
    $app = boot();
    $runs = (int) opt($o, 'runs');
    $timed = (new ProductsPerf())->timeWriters($app, $runs);
    writeJson(opt($o, 'result'), [
        ...$timed,
        'products' => count($app->make(EloquentProductRepository::class)->getAllExternalIds()),
        'stock_levels' => count($app->make(EloquentProductStockRepository::class)->getAllStockLevelsFlooredAtZero()),
    ]);
}

function listWriters(): void
{
    foreach (ProductsPerf::WRITERS as $kind => [$interval, $delay]) {
        fwrite(STDOUT, "{$kind} " . ($interval ?? 'once') . " {$delay}\n");
    }
}

$sub = $argv[1] ?? fail('missing subcommand', 64);
$o = options(array_slice($argv, 2));
match ($sub) {
    'writers' => listWriters(),
    'shapes' => cmdShapes($o),
    'writer' => cmdWriter($o),
    'load' => cmdLoad($o),
    'time-writers' => cmdTimeWriters($o),
    default => fail("unknown subcommand: {$sub}", 64),
};
