<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Application\Catalog\Enums\CreditTier;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class CreditProductPopularityRankingViewTest extends TestCase
{
    #[Test]
    public function the_view_emits_exactly_the_credit_tier_enum_labels(): void
    {
        $definition = DB::selectOne(
            "SELECT pg_get_viewdef('catalog.credit_product_popularity_ranking'::regclass) AS sql",
        );

        self::assertNotNull($definition);
        self::assertIsString($definition->sql);
        \preg_match_all("/'(Credit - Tier [^']*)'/", $definition->sql, $matches);

        $viewLabels = \array_values(\array_unique($matches[1]));
        $enumLabels = \array_map(static fn(CreditTier $tier): string => $tier->value, CreditTier::cases());

        \sort($viewLabels);
        \sort($enumLabels);

        self::assertSame($enumLabels, $viewLabels);
    }
}
