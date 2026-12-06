<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class VariationHashMigrationRollbackTest extends TestCase
{
    private const string MIGRATION = 'database/migrations/2026_03_24_110000_add_variation_hash_to_shopwired_order_products.php';

    #[Test]
    public function down_drops_the_index_in_the_shopwired_schema_before_the_column(): void
    {
        /** @var Migration&object{down: callable(): void} $migration */
        $migration = require \base_path(self::MIGRATION);

        $queries = \array_column(DB::pretend(static fn() => $migration->down()), 'query');

        self::assertSame([
            'drop index "shopwired"."order_products_oed_eid_vhash_idx"',
            'alter table "shopwired"."order_products" drop column "variation_hash"',
        ], $queries);
    }
}
