<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Infrastructure\Shopwired\CustomFields\UnknownCustomFieldReporter;
use App\Infrastructure\Shopwired\Filters\UnknownFilterGroupReporter;
use App\Providers\ShopwiredServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ShopwiredServiceProvider::class)]
final class ShopwiredServiceProviderTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function requestScopedBindings(): iterable
    {
        yield 'unknown custom field reporter' => [UnknownCustomFieldReporter::class];
        yield 'unknown filter group reporter' => [UnknownFilterGroupReporter::class];
        yield 'category repository' => [CategoryRepositoryInterface::class];
        yield 'brand repository' => [BrandRepositoryInterface::class];
        yield 'product repository' => [ProductRepositoryInterface::class];
    }

    /**
     * @param class-string $abstract
     */
    #[Test]
    #[DataProvider('requestScopedBindings')]
    public function a_binding_holding_per_request_state_is_shared_within_a_request_and_fresh_for_the_next(string $abstract): void
    {
        $first = $this->app->make($abstract);

        $this->assertSame($first, $this->app->make($abstract));

        $this->app->forgetScopedInstances();

        $this->assertNotSame($first, $this->app->make($abstract));
    }
}
