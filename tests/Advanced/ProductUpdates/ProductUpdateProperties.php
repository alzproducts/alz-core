<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Clients\ProductUpdateClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository as CacheContract;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: an update to a product's ShopWired filters or custom fields changes only the slots and fields it names, and one
 * filter job per product runs at a time. Left out: a staff edit between an update's read and write, a loss that was accepted,
 * and two custom field updates that overlap, which no document rules on.
 *
 * @phpstan-import-type History from ProductUpdateSteps
 */
#[CoversNothing]
final class ProductUpdateProperties extends AbstractPropertyTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: ShopWired answers are read with Laravel Data, which looks its settings up in an application.
        $application = new Application(\dirname(__DIR__, 3));
        $application->instance('config', new Repository(['data' => ['structure_caching' => ['enabled' => false]]]));
        $application->instance(CacheContract::class, new CacheRepository(new ArrayStore()));
        $application->register(LaravelDataServiceProvider::class);
        Facade::setFacadeApplication($application);
        Log::swap(new NullLogger());
    }

    #[Override]
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    #[Test]
    public function a_filter_update_changes_only_the_slot_it_names(): void
    {
        $this->checkHistories(static function (ProductUpdateHistory $history): void {
            foreach ($history->filterAttempts as $attempt) {
                self::assertSame($attempt->expected->comparableFilters(), $attempt->after->comparableFilters());
                self::assertSame($attempt->before->fields, $attempt->after->fields);
            }
            foreach ($history->savedSlotClears as [$attempt, $slot]) {
                self::assertArrayNotHasKey($slot, $attempt->after->filters);
            }
        });
    }

    #[Test]
    public function overlapping_filter_updates_keep_both_changes(): void
    {
        $this->checkHistories(static function (ProductUpdateHistory $history): void {
            foreach ($history->overlaps as $overlap) {
                self::assertSame($overlap->expected->comparableFilters(), $overlap->after->comparableFilters());
            }
        });
    }

    #[Test]
    public function a_custom_field_update_keeps_every_field_it_does_not_name(): void
    {
        $this->checkHistories(static function (ProductUpdateHistory $history): void {
            foreach ($history->savedFieldAttempts as [$attempt, $changes]) {
                self::assertSame(
                    \array_diff_key($attempt->before->comparableFields(), $changes),
                    \array_diff_key($attempt->after->comparableFields(), $changes),
                );
                self::assertSame($attempt->before->filters, $attempt->after->filters);
            }
        });
    }

    #[Test]
    public function a_custom_field_update_saves_the_values_it_names(): void
    {
        $this->checkHistories(static function (ProductUpdateHistory $history): void {
            foreach ($history->savedFieldAttempts as [$attempt, $changes]) {
                $values = \array_filter($changes, static fn(string|bool|array|null $value): bool => $value !== null);
                self::assertSame(
                    \array_intersect_key($attempt->expected->comparableFields(), $values),
                    \array_intersect_key($attempt->after->comparableFields(), $values),
                );
            }
        });
    }

    #[Test]
    public function a_custom_field_named_with_null_is_empty(): void
    {
        $this->checkHistories(static function (ProductUpdateHistory $history): void {
            foreach ($history->savedFieldAttempts as [$attempt, $changes]) {
                $emptied = \array_filter($changes, static fn(string|bool|array|null $value): bool => $value === null);
                self::assertSame([], \array_intersect_key($attempt->after->comparableFields(), $emptied));
            }
        });
    }

    /**
     * @param Closure(ProductUpdateHistory): void $rule
     */
    private function checkHistories(Closure $rule): void
    {
        $this->property(
            static function (array $history) use ($rule): void {
                /** @var History $history */
                $shopwired = new InMemoryShopwired(new ShopProduct($history['filters'], $history['fields']));
                $played = new ProductUpdateHistory($shopwired, self::client($shopwired));
                $played->play($history['steps']);

                $rule($played);
            },
            new ProductUpdateSteps(),
        );
    }

    private static function client(InMemoryShopwired $shopwired): ProductUpdateClient
    {
        // intentional: a new stub for each history, since a stub keeps every call it has had.
        $transport = self::createStub(ShopwiredTransportInterface::class);
        $transport->method('get')->willReturnCallback($shopwired->read(...));
        $transport->method('put')->willReturnCallback($shopwired->write(...));

        return new ProductUpdateClient($transport, new ProductClient($transport, new ProductDomainFactory()));
    }
}
