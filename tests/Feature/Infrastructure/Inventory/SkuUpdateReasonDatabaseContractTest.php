<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Inventory;

use App\Domain\Inventory\Enums\SkuUpdateReason;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class SkuUpdateReasonDatabaseContractTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function reason_check_constraint_allows_exactly_the_sku_update_reasons(): void
    {
        $definition = DB::selectOne(
            "SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = 'operations.sku_changes'::regclass AND conname = 'sku_changes_reason_check'",
        );

        self::assertNotNull($definition);

        \preg_match_all("/'(\\w+)'/", $definition->definition, $matches);
        $allowed = $matches[1];
        \sort($allowed);

        $reasons = \array_map(static fn(SkuUpdateReason $reason): string => $reason->value, SkuUpdateReason::cases());
        \sort($reasons);

        self::assertSame($reasons, $allowed);
    }
}
