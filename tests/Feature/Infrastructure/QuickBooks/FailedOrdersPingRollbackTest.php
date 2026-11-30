<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\QuickBooks;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * intentional: no DatabaseTransactions, so the rollback below ends a real top-level transaction, not a savepoint.
 */
#[CoversNothing]
final class FailedOrdersPingRollbackTest extends TestCase
{
    #[Test]
    public function a_rolled_back_failure_leaves_no_ping(): void
    {
        DB::beginTransaction();

        try {
            $id = DB::table('quickbooks.order_syncs')->insertGetId([
                'realm_id' => 'realm-failed-ping-rollback',
                'reference' => 2147461000,
                'order_external_id' => 2147461000,
                'status' => 'processing',
            ]);
            $before = DB::table('realtime.messages')->pluck('id')->all();

            DB::table('quickbooks.order_syncs')->where('id', $id)->update(['status' => 'failed']);

            $added = DB::table('realtime.messages')
                ->where('topic', 'quickbooks:failed-orders')
                ->whereNotIn('id', $before)
                ->pluck('id')
                ->all();
        } finally {
            DB::rollBack();
        }

        self::assertCount(1, $added);
        self::assertSame(0, DB::table('realtime.messages')->where('id', $added[0])->count());
    }
}
