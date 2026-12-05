<?php

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Infrastructure\Catalog\Brand\Mappers\BrandViewAssembler;
use App\Infrastructure\Catalog\Category\Mappers\CategoryViewAssembler;
use App\Infrastructure\Catalog\Product\Mappers\ProductModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductViewAssembler;
use App\Providers\ShopwiredServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ShopwiredServiceProvider::class)]
final class ShopwiredCustomFieldFactoryScopeTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function customFieldFactoryConsumers(): iterable
    {
        yield 'product model mapper' => [ProductModelMapper::class];
        yield 'product view assembler' => [ProductViewAssembler::class];
        yield 'category view assembler' => [CategoryViewAssembler::class];
        yield 'brand view assembler' => [BrandViewAssembler::class];
    }

    #[Test]
    #[DataProvider('customFieldFactoryConsumers')]
    public function consumers_are_rebuilt_per_scope_so_the_definition_cache_cannot_go_stale(string $consumer): void
    {
        $first = $this->app->make($consumer);
        self::assertSame($first, $this->app->make($consumer));

        $this->app->forgetScopedInstances();

        self::assertNotSame($first, $this->app->make($consumer));
    }
}
