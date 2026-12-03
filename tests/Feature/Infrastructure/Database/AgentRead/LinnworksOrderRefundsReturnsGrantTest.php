<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksOrderRefundsReturnsGrantTest extends TestCase
{
    private const array WITHHELD = [
        'order_refund_headers' => ['external_reference'],
        'order_refunds' => ['channel_reason', 'reason'],
        'order_returns' => ['channel_reason', 'reason'],
    ];

    #[Test]
    #[TestWith(['order_refund_headers'])]
    #[TestWith(['order_refunds'])]
    #[TestWith(['order_returns'])]
    public function the_agent_read_role_can_select_every_column_but_the_withheld_ones(string $table): void
    {
        $readable = $this->readability($table);
        $granted = \array_diff_key($readable, \array_flip(self::WITHHELD[$table]));

        $this->assertNotSame([], $granted);
        $this->assertSame([], \array_keys(\array_filter($granted, static fn(bool $r): bool => !$r)));
    }

    #[Test]
    #[TestWith(['order_refund_headers'])]
    #[TestWith(['order_refunds'])]
    #[TestWith(['order_returns'])]
    public function the_agent_read_role_cannot_select_the_withheld_columns(string $table): void
    {
        $readable = $this->readability($table);
        $withheld = \array_intersect_key($readable, \array_flip(self::WITHHELD[$table]));

        $this->assertSame(\array_fill_keys(self::WITHHELD[$table], false), $withheld);
    }

    /**
     * @return array<string, bool> column => whether agent_readonly may select it
     */
    private function readability(string $table): array
    {
        $db = DB::connection('pgsql');
        $this->assertInstanceOf(Connection::class, $db);

        $rows = $db->select(
            "SELECT column_name, has_column_privilege('agent_readonly', 'linnworks.' || table_name, column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema = 'linnworks' AND table_name = ?
             ORDER BY column_name",
            [$table],
        );

        $readable = [];
        foreach ($rows as $row) {
            $readable[(string) $row->column_name] = (bool) $row->readable;
        }

        return $readable;
    }
}
