<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\ContactSubmission;

use App\Domain\ContactSubmission\Enums\ActionStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ActionStatusDatabaseContractTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array<string, array{string, string}>
     */
    public static function statusConstraints(): array
    {
        return [
            'contact submission actions' => ['customer_service.contact_submission_actions', 'csa_status_check'],
            'call tracking actions' => ['customer_service.call_tracking_actions', 'chk_ct_actions_status'],
        ];
    }

    #[Test]
    #[DataProvider('statusConstraints')]
    public function status_check_constraint_allows_exactly_the_action_statuses(string $table, string $constraint): void
    {
        $definition = DB::selectOne(
            'SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = ?::regclass AND conname = ?',
            [$table, $constraint],
        );

        self::assertNotNull($definition, "Missing constraint {$constraint} on {$table}");
        self::assertSame(self::actionStatusValues(), self::sortedQuotedValues($definition->definition));
    }

    #[Test]
    public function potential_conversions_view_maps_every_action_status(): void
    {
        $definition = DB::selectOne(
            "SELECT pg_get_viewdef('marketing.potential_conversions_view'::regclass) AS definition",
        )->definition;

        \preg_match_all('/CASE\s+WHEN bool_or\(.*?END AS status/s', $definition, $blocks);

        self::assertNotEmpty($blocks[0]);

        foreach ($blocks[0] as $block) {
            \preg_match_all("/bool_or\\(\\(\\(\\w+\\.status\\)::text = '(\\w+)'::text\\)\\)/", $block, $mapped);
            $values = $mapped[1];
            \sort($values);

            self::assertSame(self::actionStatusValues(), $values);
        }
    }

    /**
     * @return list<string>
     */
    private static function actionStatusValues(): array
    {
        $values = \array_map(static fn(ActionStatus $status): string => $status->value, ActionStatus::cases());
        \sort($values);

        return $values;
    }

    /**
     * @return list<string>
     */
    private static function sortedQuotedValues(string $definition): array
    {
        \preg_match_all("/'(\\w+)'/", $definition, $matches);
        $values = $matches[1];
        \sort($values);

        return $values;
    }
}
