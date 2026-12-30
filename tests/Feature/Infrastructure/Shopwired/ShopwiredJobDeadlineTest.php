<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Catalog\SetProductLabelJob;
use App\Infrastructure\Jobs\Shopwired\ReconcileProductSaleStateJob;
use App\Infrastructure\Jobs\Shopwired\ReconcileShopwiredComparePriceJob;
use App\Infrastructure\Jobs\Shopwired\UpdateProductCategoryMembershipJob;
use App\Infrastructure\Jobs\Shopwired\UpdateProductCustomFieldsJob;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(AbstractJob::class)]
#[CoversClass(ShopwiredRateLimiter::class)]
final class ShopwiredJobDeadlineTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2_147_450_011;

    private const int LONGEST_SLOT_WAIT_MS = 12_000;

    private const int CATEGORY_TO_ADD = 10;

    /** @var list<string> the method of each request ShopWired got, in order */
    private array $requests = [];

    /** @var Closure(int, string): int gets the request's number, from 1, and its method, and returns the HTTP status */
    private Closure $statusOf;

    private float $jobSeconds = 0.0;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        \config(['shopwired.api_key' => 'test-key', 'shopwired.api_secret' => 'test-secret']);
        $this->statusOf = static fn(): int => 200;
        Http::fake(['*' => $this->answer(...)]);
    }

    #[Override]
    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    #[Test]
    public function a_label_job_gives_up_inside_its_timeout(): void
    {
        $this->everySlotIsWaitedFor();
        $this->statusOf = static fn(): int => 429;

        $this->assertGivesUpInsideItsTimeout(self::labelJob());
    }

    #[Test]
    public function a_compare_price_job_gives_up_inside_its_timeout(): void
    {
        $this->everySlotIsWaitedFor();
        $this->givenASyncedProduct();
        $this->statusOf = static fn(): int => 429;

        $this->assertGivesUpInsideItsTimeout(new ReconcileShopwiredComparePriceJob(IntId::from(self::PRODUCT_ID)));
    }

    #[Test]
    public function a_custom_field_job_gives_up_inside_its_timeout(): void
    {
        $this->everySlotIsWaitedFor();
        $this->givenTheLabelFieldExists();
        $this->statusOf = static fn(int $number): int => $number <= 2 ? 200 : 429;

        $this->assertGivesUpInsideItsTimeout(new UpdateProductCustomFieldsJob(IntId::from(self::PRODUCT_ID), ['custom_label_3' => 'New']));

        self::assertSame(['GET', 'PUT', 'GET'], \array_slice($this->requests, 0, 3));
    }

    #[Test]
    public function a_sale_state_job_gives_up_inside_its_timeout(): void
    {
        $this->everySlotIsWaitedFor();
        $this->givenASyncedProduct();
        $this->statusOf = static fn(int $number): int => $number % 2 === 1 ? 429 : 200;

        $this->assertGivesUpInsideItsTimeout(new ReconcileProductSaleStateJob(IntId::from(self::PRODUCT_ID)));

        self::assertSame(['GET', 'GET', 'PUT', 'PUT'], \array_slice($this->requests, 0, 4));
    }

    #[Test]
    public function a_category_job_gives_up_inside_its_timeout(): void
    {
        $this->everySlotIsWaitedFor();
        $this->statusOf = static fn(int $number): int => $number === 2 ? 200 : 429;

        $this->assertGivesUpInsideItsTimeout(
            new UpdateProductCategoryMembershipJob(IntId::from(self::PRODUCT_ID), [IntId::from(self::CATEGORY_TO_ADD)], []),
        );

        self::assertSame(['GET', 'GET', 'PUT'], \array_slice($this->requests, 0, 3));
    }

    #[Test]
    public function a_refusal_for_lack_of_time_counts_as_a_job_failure(): void
    {
        $this->everySlotIsWaitedFor();
        $this->statusOf = static fn(): int => 429;
        $job = self::labelJob();

        $refusal = $this->runThroughMiddleware($job);

        self::assertTrue($refusal?->refusedByOwnLimiter);
        self::assertNull($refusal->retryAfter);
        $job->assertNotReleased();
    }

    #[Test]
    public function a_product_update_keeps_five_attempts(): void
    {
        $this->everySlotIsFree();
        $this->statusOf = static fn(int $number, string $method): int => $method === 'PUT' && $number <= 5 ? 429 : 200;

        self::assertNull($this->runThroughMiddleware(self::labelJob()));

        self::assertSame(['GET', 'PUT', 'PUT', 'PUT', 'PUT', 'PUT'], $this->requests);
        self::assertSame(
            ['customFields' => ['brand' => 'Kept', 'custom_label_3' => 'New']],
            Http::recorded()->last()[0]->data(),
        );
    }

    #[Test]
    public function a_finished_job_leaves_no_deadline_behind(): void
    {
        $this->everySlotIsWaitedFor();
        $before = $this->secondsWaitedForASlot();
        $this->statusOf = static fn(): int => 429;

        self::assertNotNull($this->runThroughMiddleware(self::labelJob()));

        self::assertSame(self::LONGEST_SLOT_WAIT_MS / 1000, (int) $before);
        self::assertSame($before, $this->secondsWaitedForASlot());
    }

    private static function labelJob(): SetProductLabelJob
    {
        return new SetProductLabelJob(IntId::from(self::PRODUCT_ID), CustomLabelField::AdsExclude, 'New');
    }

    private function assertGivesUpInsideItsTimeout(AbstractJob $job): void
    {
        self::assertInstanceOf(ExternalServiceUnavailableException::class, $this->runThroughMiddleware($job));
        self::assertGreaterThan(0.0, $this->jobSeconds);
        self::assertLessThan($job->timeout, $this->jobSeconds);
    }

    /** @return ExternalServiceUnavailableException|null the failure that reached the queue worker */
    private function runThroughMiddleware(AbstractJob $job): ?ExternalServiceUnavailableException
    {
        $this->requests = [];
        $job->withFakeQueueInteractions();
        $startedAt = \now();

        try {
            new Pipeline($this->app)
                ->send($job)
                ->through($job->middleware())
                ->then(fn(AbstractJob $job): mixed => $this->app->call([$job, 'handle']));

            return null;
        } catch (ExternalServiceUnavailableException $e) {
            return $e;
        } finally {
            $this->jobSeconds = $startedAt->diffInSeconds(\now());
        }
    }

    private function secondsWaitedForASlot(): float
    {
        $startedAt = \now();
        $this->app->make(ShopwiredRateLimiter::class)->acquire(ShopwiredTraffic::Background);

        return $startedAt->diffInSeconds(\now());
    }

    private function everySlotIsWaitedFor(): void
    {
        $this->app->instance(RedisFactory::class, new ScriptedLimiterRedis(\array_merge(...\array_fill(0, 20, [self::LONGEST_SLOT_WAIT_MS, 0]))));
    }

    private function everySlotIsFree(): void
    {
        $this->app->instance(RedisFactory::class, new ScriptedLimiterRedis());
    }

    private function givenASyncedProduct(): void
    {
        $this->app->make(ProductSyncService::class)->refreshById(self::PRODUCT_ID);
    }

    private function givenTheLabelFieldExists(): void
    {
        $fields = Mockery::mock(CustomFieldRepositoryInterface::class);
        $fields->allows('findAll')->andReturn([new ConfiguredFieldDefinition(
            internalId: new Uuid('00000000-0000-4000-8000-000000000001'),
            base: new CustomFieldDefinition(1, 'custom_label_3', CustomFieldType::Text, null, CustomFieldItemType::Product, null, null),
            generalSettings: null,
            productSettings: null,
        )]);
        $this->app->instance(CustomFieldRepositoryInterface::class, $fields);
    }

    private function answer(Request $request): PromiseInterface
    {
        $this->requests[] = $request->method();
        $status = ($this->statusOf)(\count($this->requests), $request->method());

        return Http::response($status === 200 && $request->method() === 'GET' ? self::productOnSaleOutsideTheSaleCategory() : [], $status);
    }

    /** @return array<string, mixed> */
    private static function productOnSaleOutsideTheSaleCategory(): array
    {
        return [
            'id' => self::PRODUCT_ID,
            'sku' => 'JOB-DEADLINE',
            'gtin' => null,
            'title' => 'Clock',
            'description' => null,
            'slug' => 'job-deadline-clock',
            'url' => 'https://shop.test/clock',
            'price' => 10.0,
            'cost_price' => null,
            'sale_price' => 5.0,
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
            'filters' => [],
            'custom_fields' => ['brand' => 'Kept', 'custom_label_3' => 'Old'],
        ];
    }
}
