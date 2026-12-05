<?php

declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Infrastructure\Shopwired\Enums\FilterGroupOptionNo;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('integration')]
final class ShippingOptionsFilterGroupGuardTest extends TestCase
{
    #[Test]
    public function shipping_options_filter_group_exists_with_external_id_11412_and_option_no_25(): void
    {
        $row = DB::connection('pgsql')
            ->table('shopwired.filter_groups')
            ->where('external_id', 11412)
            ->first();

        $this->assertNotNull(
            $row,
            'Filter group with external_id=11412 must exist — the Shipping Options filter sync view depends on it',
        );
        $this->assertSame(FilterGroupOptionNo::ShippingOptions->value, (int) $row->option_no);
    }
}
