<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class AgentReadGrantsPolicyTest extends TestCase
{
    private const string ROLE = 'agent_readonly';

    private const array BUSINESS_SCHEMAS = [
        'catalog',
        'checkout',
        'customer_service',
        'linnworks',
        'marketing',
        'operations',
        'quickbooks',
        'reviews_io',
        'shopwired',
    ];

    private const string PERSONAL_DATA_COLUMN = '/(^|_)(first|last|full|buyer|contact|billing|delivery|caller|user)_?name$'
        . '|e_?mail|phone|tel(ephone)?_number|fax|address|street|town|city|post_?code|province|(billing|delivery)_state$'
        . '|(^|_)region$|(^|_)ip(_|$)|gclid|gclsrc|gbraid|wbraid|fbclid|msclkid|birth|user_agent|device_info|company'
        . '|(^|_)tracking_(number|url)$|updated_by|staff|^((external|secondary|customer)_)?reference(_num(ber)?)?$'
        . '|order_(number|references)|transaction_id|doc_number|call_sid|conversation_id|helpscout_external_id'
        . '|utm_(content|term)|voucher|^notes?$|gift_note|(^|_)comments$|additional_info|token|secret|password/i';

    private const string PERSONAL_DATA_RELATION = '/order|customer|basket|contact|call/';

    #[Test]
    public function no_relation_grants_the_agent_read_role_table_level_select(): void
    {
        $relations = \array_map(static fn(object $row): string => (string) $row->relation, $this->db()->select(
            "SELECT c.oid::regclass::text AS relation
             FROM pg_class c, aclexplode(c.relacl) a
             WHERE a.grantee = '" . self::ROLE . "'::regrole AND a.privilege_type = 'SELECT'",
        ));

        $this->assertSame([], $relations);
    }

    #[Test]
    public function the_agent_read_role_has_direct_usage_on_exactly_the_business_schemas(): void
    {
        $schemas = \array_map(static fn(object $row): string => (string) $row->nspname, $this->db()->select(
            "SELECT n.nspname
             FROM pg_namespace n, aclexplode(n.nspacl) a
             WHERE a.grantee = '" . self::ROLE . "'::regrole AND a.privilege_type = 'USAGE'
             ORDER BY n.nspname",
        ));

        $this->assertSame(self::BUSINESS_SCHEMAS, $schemas);
    }

    #[Test]
    public function no_granted_column_is_named_like_personal_data(): void
    {
        $offending = \array_values(\array_filter(
            $this->grantedColumns(),
            static fn(array $column): bool => \preg_match(self::PERSONAL_DATA_COLUMN, $column['column']) === 1,
        ));

        $this->assertNotSame([], $this->grantedColumns());
        $this->assertSame([], $offending);
    }

    #[Test]
    public function the_agent_read_role_holds_no_email_column(): void
    {
        $emailColumns = $this->db()->select(
            "SELECT table_schema || '.' || table_name || '.' || column_name AS name,
                    has_column_privilege('" . self::ROLE . "', format('%I.%I', table_schema, table_name), column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema IN ('catalog', 'shopwired') AND column_name ~* 'e_?mail'",
        );

        $this->assertContains('shopwired.orders.billing_email', \array_column($emailColumns, 'name'));
        $this->assertSame([], \array_column(\array_filter(
            $emailColumns,
            static fn(object $column): bool => (bool) $column->readable,
        ), 'name'));
    }

    #[Test]
    public function granted_json_columns_sit_only_in_catalog_or_shopwired_product_relations(): void
    {
        $offending = \array_values(\array_filter(
            $this->grantedColumns(),
            static fn(array $column): bool => \str_starts_with($column['type'], 'json')
                && (!\in_array($column['schema'], ['catalog', 'shopwired'], true)
                    || \preg_match(self::PERSONAL_DATA_RELATION, $column['relation']) === 1),
        ));

        $this->assertSame([], $offending);
    }

    /**
     * Columns the role can read: has_column_privilege ignores schema USAGE, so pg_cron's PUBLIC SELECT on cron.job
     * would count without the schema check although the role cannot reach the cron schema.
     *
     * @return list<array{schema: string, relation: string, column: string, type: string}>
     */
    private function grantedColumns(): array
    {
        return \array_map(static fn(object $row): array => [
            'schema' => (string) $row->table_schema,
            'relation' => (string) $row->table_name,
            'column' => (string) $row->column_name,
            'type' => (string) $row->data_type,
        ], $this->db()->select(
            "SELECT table_schema, table_name, column_name, data_type
             FROM information_schema.columns
             WHERE table_schema NOT IN ('pg_catalog', 'information_schema')
               AND has_schema_privilege('" . self::ROLE . "', table_schema, 'USAGE')
               AND has_column_privilege('" . self::ROLE . "', quote_ident(table_schema) || '.' || quote_ident(table_name), column_name, 'SELECT')
             ORDER BY table_schema, table_name, column_name",
        ));
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        $this->assertInstanceOf(Connection::class, $db);

        return $db;
    }
}
