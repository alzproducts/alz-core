<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Clients\ProductUpdateClient;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Carbon\CarbonInterval;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(ProductClient::class)]
#[CoversClass(ProductUpdateClient::class)]
final class ProductUpdateRetryBudgetTest extends TestCase
{
    private const int PRODUCT_ID = 500;

    private const int JOB_TIMEOUT_SECONDS = 60;

    private const int LONGEST_SLOT_WAIT_MS = 12_000;

    private float $sleptSeconds = 0.0;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Sleep::whenFakingSleep(function (CarbonInterval $duration): void {
            $this->sleptSeconds += $duration->totalSeconds;
        });
    }

    #[Override]
    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    #[Test]
    public function a_custom_field_update_gives_up_inside_the_job_timeout(): void
    {
        $this->assertGivesUpInsideTheJobTimeout(
            static fn(ProductUpdateClient $client) => $client->updateCustomFields(self::PRODUCT_ID, ['custom_label_3' => 'New']),
        );
    }

    #[Test]
    public function a_filter_update_gives_up_inside_the_job_timeout(): void
    {
        $this->assertGivesUpInsideTheJobTimeout(
            static fn(ProductUpdateClient $client) => $client->updateFilters(self::PRODUCT_ID, [7 => ['New']]),
        );
    }

    #[Test]
    public function a_product_update_survives_one_429_on_each_call(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 429)->push(self::product())->push([], 429)->push([])]);

        self::updateClient(new ScriptedLimiterRedis())->updateCustomFields(self::PRODUCT_ID, ['custom_label_3' => 'New']);

        Http::assertSentInOrder([
            static fn(Request $request): bool => $request->method() === 'GET',
            static fn(Request $request): bool => $request->method() === 'GET',
            self::writesMergedFields(...),
            self::writesMergedFields(...),
        ]);
    }

    #[Test]
    public function a_background_list_read_keeps_five_attempts(): void
    {
        Http::fake(['*' => Http::response([], 429)]);

        try {
            self::productClient(self::transport(new ScriptedLimiterRedis()))->getAllProductIds();
            self::fail('The list read did not fail');
        } catch (ExternalServiceUnavailableException) {
            Http::assertSentCount(5);
        }
    }

    /** @param Closure(ProductUpdateClient): void $update */
    private function assertGivesUpInsideTheJobTimeout(Closure $update): void
    {
        Http::fake(['*' => Http::sequence()->push([], 429)->push(self::product())->whenEmpty(Http::response([], 429))]);
        $everySlotIsWaitedFor = \array_merge(...\array_fill(0, 10, [self::LONGEST_SLOT_WAIT_MS, 0]));

        try {
            $update(self::updateClient(new ScriptedLimiterRedis($everySlotIsWaitedFor)));
            self::fail('The update did not fail');
        } catch (ExternalServiceUnavailableException) {
            Http::assertSent(static fn(Request $request): bool => $request->method() === 'PUT');
            self::assertGreaterThan(0.0, $this->sleptSeconds);
            self::assertLessThan(self::JOB_TIMEOUT_SECONDS, $this->sleptSeconds);
        }
    }

    private static function writesMergedFields(Request $request): bool
    {
        return $request->method() === 'PUT'
            && $request->data() === ['customFields' => ['brand' => 'Kept', 'custom_label_3' => 'New']];
    }

    private static function updateClient(ScriptedLimiterRedis $redis): ProductUpdateClient
    {
        $transport = self::transport($redis);

        return new ProductUpdateClient($transport, self::productClient($transport));
    }

    private static function productClient(ShopwiredHttpTransport $transport): ProductClient
    {
        return new ProductClient($transport, new ProductDomainFactory());
    }

    private static function transport(ScriptedLimiterRedis $redis): ShopwiredHttpTransport
    {
        return new ShopwiredHttpTransport(
            new ShopwiredConfig('test-api-key', 'test-api-secret'),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
            $redis->asLimiter(),
            ShopwiredTraffic::Background,
        );
    }

    /** @return array<string, mixed> */
    private static function product(): array
    {
        return [
            'id' => self::PRODUCT_ID,
            'sku' => 'SKU-1',
            'gtin' => null,
            'title' => 'Clock',
            'description' => null,
            'slug' => 'clock',
            'url' => 'https://shop.test/clock',
            'price' => 10.0,
            'cost_price' => null,
            'sale_price' => null,
            'compare_price' => null,
            'stock' => 1,
            'sort_order' => null,
            'active' => true,
            'vat_exclusive' => false,
            'vat_relief' => false,
            'weight' => null,
            'meta_title' => null,
            'meta_description' => null,
            'created_at' => '2026-01-01T00:00:00+00:00',
            'updated_at' => '2026-01-01T00:00:00+00:00',
            'variations' => [],
            'images' => [],
            'categories' => [],
            'filters' => ['7' => ['Old']],
            'custom_fields' => ['brand' => 'Kept', 'custom_label_3' => 'Old'],
        ];
    }
}
