<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\RawShopwiredTableReadRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RawShopwiredTableReadRule>
 */
final class RawShopwiredTableReadRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/RawShopwiredTableReadRule';

    private const string ORDERS_TIP = 'Read catalog.orders_view, or shopwired.orders_deduplicated for the order\'s own columns only. AGENTS.md (Canonical SQL sources) lists them and says which raw reads are valid.';

    private const string ORDER_LINES_TIP = 'Read shopwired.order_products_resolved. AGENTS.md (Canonical SQL sources) lists them and says which raw reads are valid.';

    private const string PRODUCTS_TIP = 'Read catalog.products_view, or catalog.sku_aliases to match SKUs. AGENTS.md (Canonical SQL sources) lists them and says which raw reads are valid.';

    private const string VARIATIONS_TIP = 'Read catalog.product_variations_view, or catalog.sku_aliases to match SKUs. AGENTS.md (Canonical SQL sources) lists them and says which raw reads are valid.';

    protected function getRule(): Rule
    {
        return new RawShopwiredTableReadRule(self::FIXTURES);
    }

    public function testBannedRawTableInNewSqlFails(): void
    {
        $this->analyse([self::FIXTURES . '/database/migrations/2026_12_22_400002_reads_raw_tables.php'], [
            ['SQL reads the raw table shopwired.orders.', 9, self::ORDERS_TIP],
            ['SQL reads the raw table shopwired.order_products.', 11, self::ORDER_LINES_TIP],
            ['SQL reads the raw table shopwired.products.', 13, self::PRODUCTS_TIP],
            ['SQL reads the raw table shopwired.product_variations.', 13, self::VARIATIONS_TIP],
            ['SQL reads the raw table shopwired.orders.', 22, self::ORDERS_TIP],
        ]);
    }

    public function testCanonicalViewInNewSqlPasses(): void
    {
        $this->analyse([self::FIXTURES . '/database/migrations/2026_12_22_400002_reads_canonical_views.php'], []);
    }

    public function testRawTableInExemptMigrationPasses(): void
    {
        $this->analyse([self::FIXTURES . '/database/migrations/2026_12_22_400001_exempt.php'], []);
    }

    public function testBannedRawTableInAppSqlFails(): void
    {
        $this->analyse([self::FIXTURES . '/app/Infrastructure/Repository.php'], [
            ['SQL reads the raw table shopwired.products.', 9, self::PRODUCTS_TIP],
        ]);
    }
}
