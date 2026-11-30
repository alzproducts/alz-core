<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\RealtimePolicyTopicCheck;
use Tests\Unit\Static\Support\TrackedFiles;

/**
 * A `realtime.messages` policy calling `realtime.topic()` also compares the row's `topic` with it.
 */
#[CoversNothing]
#[Group('repo-static')]
final class RealtimePolicyTopicTest extends TestCase
{
    private const string EARLIER = 'database/migrations/2099_01_01_000000_planted_earlier.php';

    private const string LATER = 'database/migrations/2099_01_02_000000_planted_later.php';

    private const string BAD = "DB::statement(\"CREATE POLICY p ON realtime.messages FOR SELECT USING (realtime.topic() = 'a')\");";

    private const string GOOD = "DB::statement(\"CREATE POLICY p ON realtime.messages FOR SELECT USING (realtime.topic() = 'a' AND topic = realtime.topic())\");";

    private const string ROW_TOPIC_MIGRATION = 'database/migrations/2026_11_30_200000_match_row_topic_realtime_messages_policy.php';

    private const string REPLACED_MIGRATION = 'database/migrations/2026_11_30_100000_create_quickbooks_order_syncs_failed_orders_ping.php';

    #[Test]
    public function no_migration_leaves_a_realtime_policy_open_to_other_topics(): void
    {
        $root = \base_path();

        $this->assertSame([], RealtimePolicyTopicCheck::violations(TrackedFiles::list($root), TrackedFiles::reader($root)));
    }

    #[Test]
    public function the_replaced_policy_is_reported_without_the_migration_that_replaces_it(): void
    {
        $root = \base_path();
        $paths = TrackedFiles::list($root);
        $this->assertContains(self::ROW_TOPIC_MIGRATION, $paths);

        $this->assertSame(
            [self::violation('quickbooks_failed_orders_staff_select', self::REPLACED_MIGRATION)],
            RealtimePolicyTopicCheck::violations(\array_values(\array_diff($paths, [self::ROW_TOPIC_MIGRATION])), TrackedFiles::reader($root)),
        );
    }

    /**
     * @return iterable<string, array{string, string}> statement, reported policy name
     */
    public static function openPolicies(): iterable
    {
        yield 'create' => [self::BAD, 'p'];
        yield 'alter' => ['DB::statement("ALTER POLICY p ON realtime.messages USING (realtime.topic() = \'a\')");', 'p'];
        yield 'lower case, quoted table, split across lines' => [
            "DB::statement(<<<'SQL'\n    create policy p\n    on \"realtime\".\"messages\"\n    using (\n        realtime.topic() = 'a'\n    )\n    SQL);",
            'p',
        ];
        yield 'escaped quoted name' => ['DB::statement("CREATE POLICY \"Staff read\" ON realtime.messages USING (realtime.topic() = \'a\')");', 'Staff read'];
        yield 'single-quoted PHP string' => ["DB::statement('CREATE POLICY p ON realtime.messages USING (realtime.topic() = \\'a\\')');", 'p'];
        yield 'interpolated name' => ['DB::statement("CREATE POLICY {$name} ON realtime.messages USING (realtime.topic() = \'a\')");', '{$name}'];
        yield 'comparison only inside a literal' => [
            "DB::statement(\"CREATE POLICY p ON realtime.messages USING (realtime.topic() = 'topic = realtime.topic()')\");",
            'p',
        ];
        yield 'comparison only in a SQL comment' => [
            "DB::statement(\"CREATE POLICY p ON realtime.messages USING (realtime.topic() = 'a' -- topic = realtime.topic()\n)\");",
            'p',
        ];
        yield 'comparison only in WITH CHECK' => [
            'DB::statement("CREATE POLICY p ON realtime.messages USING (realtime.topic() = \'a\') WITH CHECK (topic = realtime.topic())");',
            'p',
        ];
        yield 'parenthesis inside a literal' => [
            "DB::statement(\"CREATE POLICY p ON realtime.messages USING (extension <> ')' AND realtime.topic() = 'a')\");",
            'p',
        ];
        yield 'non-ASCII before and inside the statement' => [
            "\$note = 'éééééééééééééééééééé'; DB::statement(\"CREATE POLICY p ON realtime.messages USING (extension <> 'éééééééééé' AND realtime.topic() = 'a')\");",
            'p',
        ];
        yield 'another table alias' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (m.topic = realtime.topic())");', 'p'];
        yield 'inequality' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (topic != realtime.topic())");', 'p'];
        yield 'another column' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (realtime.topic() = topic_name)");', 'p'];
        yield 'column ending in topic' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (old_topic = realtime.topic())");', 'p'];
    }

    #[Test]
    #[DataProvider('openPolicies')]
    public function a_policy_open_to_other_topics_is_reported(string $statement, string $name): void
    {
        $this->assertSame([self::violation($name, self::EARLIER)], self::check([self::EARLIER => $statement]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedStatements(): iterable
    {
        yield 'row topic first' => [self::GOOD];
        yield 'call first' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (realtime.topic() = topic)");'];
        yield 'table-qualified column' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (messages.topic = realtime.topic())");'];
        yield 'no topic call' => ['DB::statement("CREATE POLICY p ON realtime.messages USING (extension = \'broadcast\')");'];
        yield 'insert policy without USING' => ['DB::statement("CREATE POLICY p ON realtime.messages FOR INSERT WITH CHECK (realtime.topic() = \'a\')");'];
        yield 'another table' => ['DB::statement("CREATE POLICY p ON public.messages USING (realtime.topic() = \'a\')");'];
        yield 'PHP comment' => ["// CREATE POLICY p ON realtime.messages USING (realtime.topic() = 'a')"];
        yield 'USING of a later statement' => [
            'DB::statement("ALTER POLICY p ON realtime.messages TO authenticated"); DB::statement("SELECT 1 FROM t JOIN u USING (realtime.topic())");',
        ];
    }

    #[Test]
    #[DataProvider('acceptedStatements')]
    public function an_accepted_statement_passes(string $statement): void
    {
        $this->assertSame([], self::check([self::EARLIER => $statement]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function replacements(): iterable
    {
        yield 'create' => [self::GOOD];
        yield 'alter with USING' => ['DB::statement("ALTER POLICY p ON realtime.messages USING (topic = realtime.topic())");'];
        yield 'same unquoted name in upper case' => ['DB::statement("CREATE POLICY P ON realtime.messages USING (topic = realtime.topic())");'];
    }

    #[Test]
    #[DataProvider('replacements')]
    public function a_later_migration_replaces_an_open_policy(string $replacement): void
    {
        $this->assertSame([], self::check([self::LATER => $replacement, self::EARLIER => self::BAD]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonReplacements(): iterable
    {
        yield 'drop' => ['DB::statement("DROP POLICY p ON realtime.messages");'];
        yield 'alter without USING' => ['DB::statement("ALTER POLICY p ON realtime.messages TO authenticated");'];
        yield 'another policy name' => ['DB::statement("CREATE POLICY q ON realtime.messages USING (topic = realtime.topic())");'];
        yield 'quoted name differing in case' => ['DB::statement(\'CREATE POLICY "P" ON realtime.messages USING (topic = realtime.topic())\');'];
        yield 'commented-out create' => ["/* CREATE POLICY p ON realtime.messages USING (topic = realtime.topic()) */\n// " . self::GOOD];
        yield 'create commented out in SQL' => ["DB::statement(\"\n-- CREATE POLICY p ON realtime.messages USING (topic = realtime.topic())\n\");"];
    }

    #[Test]
    #[DataProvider('nonReplacements')]
    public function a_later_migration_without_a_replacement_keeps_the_open_policy_reported(string $later): void
    {
        $this->assertSame([self::violation('p', self::EARLIER)], self::check([self::EARLIER => self::BAD, self::LATER => $later]));
    }

    #[Test]
    public function every_statement_in_the_deciding_migration_is_judged(): void
    {
        $this->assertSame([self::violation('p', self::EARLIER)], self::check([self::EARLIER => self::BAD . "\n" . self::GOOD]));
    }

    #[Test]
    public function an_interpolated_name_is_never_replaced(): void
    {
        $open = 'DB::statement("CREATE POLICY {$name} ON realtime.messages USING (realtime.topic() = \'a\')");';
        $closed = 'DB::statement("CREATE POLICY {$name} ON realtime.messages USING (topic = realtime.topic())");';

        $this->assertSame([self::violation('{$name}', self::EARLIER)], self::check([self::EARLIER => $open, self::LATER => $closed]));
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], RealtimePolicyTopicCheck::violations([], static fn(string $path): string => ''));
    }

    #[Test]
    public function a_listing_without_migrations_fails_closed(): void
    {
        $this->assertSame(['no migration in the listing'], RealtimePolicyTopicCheck::violations(['README.md'], static fn(string $path): string => self::BAD));
    }

    /**
     * @param array<string, string> $migrations path => body
     *
     * @return list<string>
     */
    private static function check(array $migrations): array
    {
        return RealtimePolicyTopicCheck::violations(\array_keys($migrations), static fn(string $path): string => "<?php\n{$migrations[$path]}\n");
    }

    private static function violation(string $name, string $path): string
    {
        return "realtime.messages policy {$name} calls realtime.topic() without topic = realtime.topic() in {$path}";
    }
}
