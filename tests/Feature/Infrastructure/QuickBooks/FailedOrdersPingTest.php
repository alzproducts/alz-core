<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\QuickBooks;

use App\Domain\Access\Enums\Role;
use App\Domain\Access\Enums\RoleTier;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCase;

/**
 * The `quickbooks.order_syncs` ping trigger and the staff-only `realtime.messages` SELECT policy.
 */
#[CoversNothing]
final class FailedOrdersPingTest extends TestCase
{
    use DatabaseTransactions;

    private const string TOPIC = 'quickbooks:failed-orders';

    private const string REALM = 'realm-failed-ping';

    private int $nextReference = 2147460000;

    /**
     * intentional: a shared local Supabase keeps pings committed by real sync runs; reads skip them.
     *
     * @var list<string>
     */
    private array $preexistingMessageIds = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        /** @var list<string> $ids */
        $ids = DB::table('realtime.messages')->pluck('id')->all();
        $this->preexistingMessageIds = $ids;
    }

    #[Test]
    public function processing_to_failed_adds_one_private_broadcast_on_the_failed_orders_topic(): void
    {
        $message = $this->failedPingMessage();

        self::assertSame(self::TOPIC, $message->topic);
        self::assertSame('changed', $message->event);
        self::assertTrue($message->private);
        self::assertSame('broadcast', $message->extension);
    }

    #[Test]
    public function the_failed_ping_payload_holds_only_its_id(): void
    {
        $message = $this->failedPingMessage();

        $payload = \json_decode((string) $message->payload, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame(['id'], \array_keys($payload));
        self::assertSame($message->id, $payload['id']);
    }

    #[Test]
    public function failed_to_pending_adds_one_ping(): void
    {
        $id = $this->insertSync('failed');

        $added = $this->pingsAddedBy(static function () use ($id): void {
            DB::table('quickbooks.order_syncs')->where('id', $id)->update(['status' => 'pending']);
        });

        self::assertCount(1, $added);
        self::assertSame(self::TOPIC, $added[0]->topic);
    }

    #[Test]
    public function a_claim_upsert_moving_failed_to_processing_adds_one_ping(): void
    {
        $reference = $this->nextReference++;
        $this->insertSync('failed', $reference);

        $added = $this->pingsAddedBy(static function () use ($reference): void {
            DB::statement(<<<'SQL'
                INSERT INTO quickbooks.order_syncs AS s (realm_id, reference, order_external_id, status)
                VALUES (?, ?, ?, 'processing')
                ON CONFLICT (realm_id, reference) DO UPDATE SET status = 'processing', attempts = s.attempts + 1
                SQL, [self::REALM, $reference, $reference]);
        });

        self::assertSame(
            'processing',
            DB::table('quickbooks.order_syncs')->where('realm_id', self::REALM)->where('reference', $reference)->value('status'),
        );
        self::assertCount(1, $added);
        self::assertSame(self::TOPIC, $added[0]->topic);
    }

    #[Test]
    public function processing_to_synced_adds_no_ping(): void
    {
        $id = $this->insertSync('processing');

        $added = $this->pingsAddedBy(static function () use ($id): void {
            DB::table('quickbooks.order_syncs')->where('id', $id)->update(['status' => 'synced']);
        });

        self::assertSame([], $added);
    }

    #[Test]
    public function one_update_failing_twenty_rows_adds_exactly_one_ping(): void
    {
        $ids = [];
        for ($i = 0; $i < 20; ++$i) {
            $ids[] = $this->insertSync('processing');
        }

        $added = $this->pingsAddedBy(static function () use ($ids): void {
            $updated = DB::table('quickbooks.order_syncs')->whereIn('id', $ids)->update(['status' => 'failed']);
            self::assertSame(20, $updated);
        });

        self::assertCount(1, $added);
    }

    #[Test]
    public function the_trigger_function_is_a_security_definer_owned_by_postgres_with_an_empty_search_path(): void
    {
        $function = DB::selectOne(<<<'SQL'
            SELECT p.prosecdef, array_to_json(p.proconfig)::text AS config, pg_get_userbyid(p.proowner) AS owner
            FROM pg_proc p
            WHERE p.oid = 'quickbooks.send_failed_orders_ping()'::regprocedure
            SQL);
        self::assertNotNull($function);

        self::assertTrue($function->prosecdef);
        self::assertSame(['search_path=""'], \json_decode((string) $function->config, true, flags: JSON_THROW_ON_ERROR));
        self::assertSame('postgres', $function->owner);
    }

    #[Test]
    public function order_syncs_carries_the_ping_trigger(): void
    {
        $trigger = DB::selectOne(<<<'SQL'
            SELECT t.tgfoid::regprocedure::text AS function
            FROM pg_trigger t
            WHERE t.tgrelid = 'quickbooks.order_syncs'::regclass AND t.tgname = 'order_syncs_failed_orders_ping'
            SQL);

        self::assertNotNull($trigger);
        self::assertSame('quickbooks.send_failed_orders_ping()', $trigger->function);
    }

    #[Test]
    public function staff_session_reads_the_failed_ping_message(): void
    {
        $message = $this->failedPingMessage();

        self::assertSame([$message->id], $this->visibleMessageIds());
    }

    /**
     * @return iterable<string, array{Role}>
     */
    public static function roles(): iterable
    {
        foreach (Role::cases() as $role) {
            yield $role->value => [$role];
        }
    }

    #[Test]
    #[DataProvider('roles')]
    public function only_staff_tier_roles_read_the_failed_ping_message(Role $role): void
    {
        $message = $this->failedPingMessage();

        $visible = $this->visibleMessageIds(appMetadata: ['role_name' => $role->value]);

        self::assertSame($role->belongsTo(RoleTier::Staff) ? [$message->id] : [], $visible);
    }

    #[Test]
    public function an_unapproved_admin_reads_nothing(): void
    {
        $this->failedPingMessage();

        self::assertSame([], $this->visibleMessageIds(appMetadata: ['is_approved' => false, 'role_name' => 'admin']));
    }

    #[Test]
    public function an_aal1_session_reads_nothing(): void
    {
        $this->failedPingMessage();

        self::assertSame([], $this->visibleMessageIds(aal: 'aal1'));
    }

    #[Test]
    public function a_staff_session_on_another_quickbooks_topic_reads_nothing(): void
    {
        DB::statement("SELECT realtime.send('{}'::jsonb, 'changed', 'quickbooks:other', true)");
        self::assertSame(1, $this->newMessages()->where('topic', 'quickbooks:other')->count());

        self::assertSame([], $this->visibleMessageIds(topic: 'quickbooks:other'));
    }

    #[Test]
    public function a_staff_session_on_the_failed_orders_topic_reads_nothing_stored_on_another_topic(): void
    {
        DB::statement("SELECT realtime.send('{}'::jsonb, 'changed', 'quickbooks:other', true)");
        self::assertSame(1, $this->newMessages()->where('topic', 'quickbooks:other')->count());

        self::assertSame([], $this->visibleMessageIds());
    }

    #[Test]
    public function a_presence_row_on_the_failed_orders_topic_is_not_readable(): void
    {
        DB::insert(
            "INSERT INTO realtime.messages (topic, extension, private, inserted_at) VALUES (?, 'presence', true, now() AT TIME ZONE 'utc')",
            [self::TOPIC],
        );
        self::assertSame(1, $this->newMessages()->where('topic', self::TOPIC)->count());

        self::assertSame([], $this->visibleMessageIds());
    }

    #[Test]
    public function anon_reads_nothing_even_with_staff_claims(): void
    {
        $this->failedPingMessage();

        self::assertSame([], $this->visibleMessageIds(role: 'anon'));
    }

    #[Test]
    public function supabase_api_roles_hold_no_privilege_on_order_syncs(): void
    {
        $grantees = DB::table('information_schema.role_table_grants')
            ->where('table_schema', 'quickbooks')
            ->where('table_name', 'order_syncs')
            ->pluck('grantee')
            ->all();

        self::assertContains('postgres', $grantees, 'role_table_grants shows no grant at all on order_syncs');
        self::assertSame([], \array_values(\array_intersect($grantees, ['anon', 'authenticated', 'service_role'])));
    }

    private function newMessages(): Builder
    {
        return DB::table('realtime.messages')->whereNotIn('id', $this->preexistingMessageIds);
    }

    private function failedPingMessage(): stdClass
    {
        $id = $this->insertSync('processing');

        $added = $this->pingsAddedBy(static function () use ($id): void {
            DB::table('quickbooks.order_syncs')->where('id', $id)->update(['status' => 'failed']);
        });

        self::assertCount(1, $added);

        return $added[0];
    }

    /**
     * @return list<stdClass>
     */
    private function pingsAddedBy(callable $write): array
    {
        $before = DB::table('realtime.messages')->pluck('id')->all();

        $write();

        /** @var list<stdClass> $added */
        $added = DB::table('realtime.messages')
            ->select(['id', 'topic', 'event', 'private', 'extension', 'payload'])
            ->whereNotIn('id', $before)
            ->get()
            ->all();

        return $added;
    }

    private function insertSync(string $status, ?int $reference = null): string
    {
        $reference ??= $this->nextReference++;

        $id = DB::table('quickbooks.order_syncs')->insertGetId([
            'realm_id' => self::REALM,
            'reference' => $reference,
            'order_external_id' => $reference,
            'status' => $status,
        ]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * Reads `realtime.messages` under the staff session settings, with the given overrides.
     *
     * @param array<string, mixed> $appMetadata
     *
     * @return list<string>
     */
    private function visibleMessageIds(
        array $appMetadata = [],
        string $aal = 'aal2',
        string $topic = self::TOPIC,
        string $role = 'authenticated',
    ): array {
        $claims = [
            'aal' => $aal,
            'app_metadata' => ['is_approved' => true, 'role_name' => 'standard', ...$appMetadata],
        ];

        DB::select("SELECT set_config('request.jwt.claims', ?, true)", [\json_encode($claims, JSON_THROW_ON_ERROR)]);
        DB::select("SELECT set_config('realtime.topic', ?, true)", [$topic]);
        DB::statement("SET LOCAL ROLE {$role}");

        try {
            /** @var list<string> $ids */
            $ids = $this->newMessages()->pluck('id')->all();
        } finally {
            DB::statement('RESET ROLE');
        }

        return $ids;
    }
}
