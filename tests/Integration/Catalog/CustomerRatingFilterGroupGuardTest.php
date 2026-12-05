<?php

declare(strict_types=1);

namespace Tests\Integration\Catalog;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('integration')]
final class CustomerRatingFilterGroupGuardTest extends TestCase
{
    #[Test]
    public function customer_rating_filter_group_exists_with_option_no_15(): void
    {
        $row = DB::connection('pgsql')
            ->table('shopwired.filter_groups')
            ->where('option_no', 15)
            ->first();

        $this->assertNotNull($row, 'Filter group with option_no=15 must exist — the rating filter sync view depends on it');
        $this->assertSame('Customer Rating', $row->title);
    }
}
