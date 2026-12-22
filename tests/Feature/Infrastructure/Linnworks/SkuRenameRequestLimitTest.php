<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Inventory\UseCases\UpdateSkuUseCase;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Inventory\SkuUpdateFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Clients\InventoryClient;
use App\Infrastructure\Linnworks\Clients\InventoryUpdateClient;
use App\Infrastructure\Linnworks\LinnworksConfig;
use App\Infrastructure\Linnworks\LinnworksErrorHandler;
use App\Infrastructure\Linnworks\LinnworksHttpTransport;
use App\Infrastructure\Linnworks\LinnworksSessionManager;
use App\Infrastructure\Support\TransientLogThrottle;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateSkuUseCase::class)]
#[CoversClass(LinnworksHttpTransport::class)]
final class SkuRenameRequestLimitTest extends TestCase
{
    private const string STOCK_ITEM_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string SIGN_IN = '/api/Auth/AuthorizeByApplication';

    private const string LOOKUP = '/api/Inventory/GetStockItemIdsBySKU';

    private const string RENAME = '/api/Inventory/UpdateInventoryItemField';

    private const string READ_BACK = '/api/Stock/GetStockItemsFullByIds';

    private bool $linnworksHangs = false;

    /** @var array<string, int> */
    private array $attempts = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Http::fake($this->answer(...));

        $config = new LinnworksConfig('id', 'secret', 'token');
        $sessions = new LinnworksSessionManager($config, $this->app->make(LockableCacheInterface::class));
        $sessions->invalidate();
        $transport = new LinnworksHttpTransport(
            $config,
            $sessions,
            new LinnworksErrorHandler($this->app->make(TransientLogThrottle::class)),
        );
        $inventoryClient = new InventoryClient($transport);
        $this->app->instance(InventoryClientInterface::class, $inventoryClient);
        $this->app->instance(InventoryUpdateClientInterface::class, new InventoryUpdateClient($transport, $inventoryClient));
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function linnworksFailures(): iterable
    {
        yield 'no answer' => [true, 1];
        yield 'error answer' => [false, 2];
    }

    #[Test]
    #[DataProvider('linnworksFailures')]
    public function limits_linnworks_attempts_during_a_sku_rename(bool $hangs, int $attempts): void
    {
        $this->linnworksHangs = $hangs;
        Event::fake([ManagerAlertEvent::class]);
        $this->mock(BasicProductUpdateClientInterface::class);
        $this->mock(ProductClientInterface::class);
        $this->mock(SkuChangeRepositoryInterface::class)->allows(['create' => 'audit-id', 'transition' => true]);
        $this->mock(ProductRepositoryInterface::class)->allows('getBasicProduct')->andReturn(new ProductVariation(
            id: 501,
            productExternalId: 500,
            sku: 'OLD',
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 0,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        ));

        try {
            $this->app->make(UpdateSkuUseCase::class)
                ->execute(UpdateSkuCommand::provided('OLD', Sku::fromTrusted('NEW'), SkuUpdateReason::Other));
            self::fail('The rename did not fail');
        } catch (SkuUpdateFailedException) {
            self::assertSame($attempts, $this->attempts[self::RENAME]);
            self::assertSame($attempts, $this->attempts[self::READ_BACK]);
        }
    }

    #[Test]
    public function other_linnworks_reads_keep_the_default_attempts(): void
    {
        try {
            $this->app->make(InventoryClientInterface::class)->getStockItemFull(new Guid(self::STOCK_ITEM_ID));
            self::fail('The read did not fail');
        } catch (ExternalServiceUnavailableException) {
            self::assertSame(3, $this->attempts[self::READ_BACK]);
        }
    }

    private function answer(Request $request): PromiseInterface
    {
        $path = (string) \parse_url($request->url(), \PHP_URL_PATH);
        $this->attempts[$path] = ($this->attempts[$path] ?? 0) + 1;

        return match (true) {
            $path === self::SIGN_IN => Http::response(['Token' => 'token', 'Server' => 'https://eu-ext.linnworks.net', 'TTL' => 3600]),
            $path === self::LOOKUP => Http::response(['Items' => [['StockItemId' => self::STOCK_ITEM_ID, 'SKU' => 'OLD']]]),
            $this->linnworksHangs => Http::failedConnection()($request),
            default => Http::response([], 503),
        };
    }
}
