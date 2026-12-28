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
final class AvailabilityFilterGroupGuardTest extends TestCase
{
    #[Test]
    public function availability_filter_group_exists_with_external_id_11413_and_option_no_11(): void
    {
        $row = DB::connection('pgsql')
            ->table('shopwired.filter_groups')
            ->where('external_id', 11413)
            ->first();

        $this->assertNotNull(
            $row,
            'Filter group with external_id=11413 must exist — the Availability filter sync view depends on it',
        );
        $this->assertSame(FilterGroupOptionNo::Availability->value, (int) $row->option_no);
    }
}
