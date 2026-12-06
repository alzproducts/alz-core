<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Domain\ValueObjects\TaxRate;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(TaxRate::class)]
final class CatalogViewStandardVatRateTest extends TestCase
{
    #[Test]
    public function every_view_tax_config_rate_equals_the_domain_standard_rate(): void
    {
        $rates = DB::select(<<<'SQL'
            SELECT schemaname || '.' || viewname AS view, substring(definition from '([0-9.]+) AS standard_vat_rate') AS rate
            FROM pg_views
            WHERE definition LIKE '%standard_vat_rate%'
            ORDER BY 1
            SQL);

        self::assertSame(['catalog.product_variations_view', 'catalog.products_view'], \array_column($rates, 'view'));

        foreach ($rates as $row) {
            self::assertSame(TaxRate::standard()->toDecimal(), (float) $row->rate, $row->view);
        }
    }
}
