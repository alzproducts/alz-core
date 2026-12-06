<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Queries\ProductList;

use App\Infrastructure\Catalog\Queries\ProductList\ProductListScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProductListScope::class)]
final class ProductListSearchIndexTest extends TestCase
{
    use DatabaseTransactions;

    private const string INDEX = 'idx_shopwired_products_title_search_gin';

    #[Test]
    public function the_title_gin_index_matches_the_search_vector_expression(): void
    {
        DB::statement('SET LOCAL enable_seqscan = off');

        $plan = \implode("\n", \array_map(
            static fn(object $row): string => \implode(' ', (array) $row),
            DB::select(
                'EXPLAIN SELECT id FROM shopwired.products WHERE ' . ProductListScope::TITLE_SEARCH_VECTOR . " @@ websearch_to_tsquery('english', ?)",
                ['lamp'],
            ),
        ));

        self::assertStringContainsString(self::INDEX, $plan);
    }
}
