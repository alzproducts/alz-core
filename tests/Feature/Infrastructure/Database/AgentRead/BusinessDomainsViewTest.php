<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class BusinessDomainsViewTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    private const int GUEST = 0;

    private const string DOMAIN = 'acme-widgets.example';

    private const string STAFF_DOMAIN = 'ourstaff.example';

    private const string TRADE_DOMAIN = 'resellerco.example';

    private const string SHIPPING_CHARGE_SKU = '100324';

    private const array COLUMNS = [
        'domain', 'buyer_class', 'order_count', 'total_inc_vat', 'average_order_inc_vat', 'first_order_on',
        'last_order_on', 'order_count_last_12_months', 'total_inc_vat_last_12_months', 'median_days_between_orders',
        'buyer_count', 'line_count', 'unit_count', 'distinct_product_count', 'top_product_sku', 'top_product_title',
    ];

    private int $nextExternalId = 2_147_300_000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db()->table('catalog.buyer_class_rules')->insert([
            ['pattern' => self::STAFF_DOMAIN, 'match_type' => 'exact', 'buyer_class' => 'staff', 'priority' => 10],
            ['pattern' => self::TRADE_DOMAIN, 'match_type' => 'exact', 'buyer_class' => 'trade', 'priority' => 55],
        ]);
    }

    #[Test]
    public function the_agent_read_role_reads_every_business_domain_column(): void
    {
        $order = $this->order('buyer@' . self::DOMAIN, '600.00');
        $this->line($order, 'WIDGET-1', 1, '500.00');

        $this->db()->statement('GRANT agent_readonly TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE agent_readonly');
        $row = $this->row(self::DOMAIN);
        $this->db()->statement('RESET ROLE');

        $this->assertNotNull($row);
        $this->assertSame(self::COLUMNS, \array_keys($row));
        $this->assertSame([self::DOMAIN, '600.00'], [$row['domain'], $row['total_inc_vat']]);
    }

    #[Test]
    public function the_api_roles_cannot_read_the_business_domains_view(): void
    {
        $holders = \array_column($this->db()->select(
            "SELECT DISTINCT a.grantee::regrole::text AS grantee
             FROM pg_class c, aclexplode(c.relacl) a
             WHERE c.oid = 'catalog.business_domains_view'::regclass AND a.grantee <> 0",
        ), 'grantee');

        $this->assertContains('postgres', $holders);
        foreach (['authenticated', 'anon'] as $role) {
            $this->assertNotContains($role, $holders);
            $this->assertFalse($this->db()->scalar(
                "SELECT has_any_column_privilege(?, 'catalog.business_domains_view', 'SELECT, INSERT, UPDATE, REFERENCES')
                    OR has_table_privilege(?, 'catalog.business_domains_view', 'DELETE, TRUNCATE, TRIGGER')",
                [$role, $role],
            ));
        }
    }

    #[Test]
    public function the_business_domains_view_never_returns_an_address(): void
    {
        $emails = [
            '  Buyer@Padded-Co.EXAMPLE ', 'a@b@two-signs.example', 'no-sign.example', 'someone@localhost', '',
            'spaced name@spaced-co.example', '@no-mailbox.example', 'trailing@dot-co.example.',
        ];
        foreach ($emails as $email) {
            $this->order($email, '900.00');
        }

        $rows = $this->db()->select('SELECT v::text AS content FROM catalog.business_domains_view v');

        $this->assertSame('padded-co.example', $this->row('padded-co.example')['domain'] ?? null);
        $this->assertSame([], \array_values(\array_filter(
            \array_column($rows, 'content'),
            static fn(string $content): bool => \str_contains($content, '@'),
        )));
    }

    #[Test]
    public function a_business_domain_row_sums_its_orders(): void
    {
        $this->order('first.buyer@' . self::DOMAIN, '100.00', '2024-03-01 10:00:00+00');
        $this->order('second.buyer@' . self::DOMAIN, '50.00', '2024-03-11 10:00:00+00');
        // intentional: 23:30 UTC in June is the next day in London.
        $this->order(' First.Buyer@' . self::DOMAIN, '30.01', '2024-06-30 23:30:00+00');
        $this->order('third.buyer@' . self::DOMAIN, '7000.00', '2023-01-01 10:00:00+00', status: 'cancelled');
        $this->order('fourth.buyer@' . self::DOMAIN, '8000.00', '2025-01-01 10:00:00+00', status: 'refunded');

        $this->assertRow([
            'buyer_class' => 'business',
            'order_count' => 3,
            'total_inc_vat' => '180.01',
            'average_order_inc_vat' => '60.00',
            'first_order_on' => '2024-03-01',
            'last_order_on' => '2024-07-01',
            'median_days_between_orders' => 61.0,
            'buyer_count' => 2,
        ]);
    }

    #[Test]
    public function a_domain_with_one_order_has_no_median_gap(): void
    {
        $this->order('buyer@' . self::DOMAIN, '600.00');

        $this->assertRow(['order_count' => 1, 'median_days_between_orders' => null]);
    }

    #[Test]
    public function an_old_order_is_left_out_of_the_last_12_months(): void
    {
        $now = CarbonImmutable::now();
        $this->order('buyer@' . self::DOMAIN, '500.00', $now->subMonthsNoOverflow(12)->subDays(2)->toIso8601String());
        $this->order('buyer@' . self::DOMAIN, '40.00', $now->subMonthsNoOverflow(12)->addDays(2)->toIso8601String());

        $this->assertRow([
            'order_count' => 2,
            'total_inc_vat' => '540.00',
            'order_count_last_12_months' => 1,
            'total_inc_vat_last_12_months' => '40.00',
        ]);
    }

    #[Test]
    public function a_business_domain_row_sums_its_product_lines(): void
    {
        $older = $this->order('buyer@' . self::DOMAIN, '600.00', '2024-03-01 10:00:00+00');
        $this->line($older, 'WIDGET-B', 2, '60.00', 'Old widget B title');
        $this->line($older, 'WIDGET-C', 5, '100.00', 'Widget C');
        $this->line($older, self::SHIPPING_CHARGE_SKU, 1, '300.00', 'Adhoc shipping');
        $newer = $this->order('buyer@' . self::DOMAIN, '600.00', '2024-04-01 10:00:00+00');
        $this->line($newer, 'WIDGET-B', 1, '40.00', 'Widget B');
        $this->line($newer, 'WIDGET-D', 4, '10.00', 'Widget D');

        // B and C tie on 100.00, so the lower SKU wins; the order total counts once however many lines it has.
        $this->assertRow([
            'total_inc_vat' => '1200.00',
            'line_count' => 4,
            'unit_count' => 12,
            'distinct_product_count' => 3,
            'top_product_sku' => 'WIDGET-B',
            'top_product_title' => 'Widget B',
        ]);
    }

    #[Test]
    public function lines_with_a_blank_sku_count_as_lines_but_never_as_a_product(): void
    {
        $order = $this->order('buyer@' . self::DOMAIN, '600.00');
        $this->line($order, '', 3, '400.00', 'No SKU');
        $this->line($order, 'WIDGET-1', 1, '20.00', 'Widget 1');

        $this->assertRow([
            'line_count' => 2,
            'unit_count' => 4,
            'distinct_product_count' => 1,
            'top_product_sku' => 'WIDGET-1',
            'top_product_title' => 'Widget 1',
        ]);
    }

    #[Test]
    public function the_business_domains_view_agrees_with_the_orders_view_class(): void
    {
        $domains = [
            'nhs' => 'leedsth.nhs.uk',
            'government' => 'kent.gov.uk',
            'school' => 'stmarys.kent.sch.uk',
            'care_home' => 'sunnysidecarehomes.example',
            'personal' => 'gmail.com',
            'staff' => self::STAFF_DOMAIN,
            'business' => self::DOMAIN,
            'trade' => self::TRADE_DOMAIN,
        ];
        $classes = [];
        $orderIds = [];
        foreach ($domains as $domain) {
            $orderIds[$domain] = $this->order('someone@' . $domain, '900.00');
        }
        foreach ($orderIds as $domain => $orderId) {
            $classes[$domain] = $this->ordersViewClass($orderId);
        }
        $unknown = $this->order('not-an-email', '900.00');

        $this->assertSame(\array_flip($domains), $classes);
        $this->assertSame('unknown', $this->ordersViewClass($unknown));
        $shown = $this->db()->table('catalog.business_domains_view')
            ->whereIn('domain', $domains)
            ->orderBy('domain')
            ->pluck('buyer_class', 'domain')
            ->all();
        $this->assertSame([self::DOMAIN => 'business', self::TRADE_DOMAIN => 'trade'], $shown);
    }

    #[Test]
    public function a_staff_billed_order_counts_for_its_customers_domain(): void
    {
        $customer = $this->customer('Procurement@' . self::DOMAIN);
        $this->order('sales@' . self::STAFF_DOMAIN, '300.00', customerId: $customer);
        $this->order('procurement@' . self::DOMAIN, '250.00');

        $this->assertRow(['order_count' => 2, 'total_inc_vat' => '550.00', 'buyer_count' => 1]);
        $this->assertNull($this->row(self::STAFF_DOMAIN));
    }

    #[Test]
    public function an_order_with_an_unusable_billing_email_counts_for_its_customers_domain(): void
    {
        $customer = $this->customer('buyer@' . self::DOMAIN);
        $this->order('', '600.00', customerId: $customer);

        $this->assertRow(['order_count' => 1, 'buyer_count' => 1]);
    }

    #[Test]
    public function a_business_billed_order_keeps_its_own_domain_whoever_its_customer_is(): void
    {
        $customer = $this->customer('buyer@other-company.example');
        $this->order('buyer@' . self::DOMAIN, '600.00', customerId: $customer);

        $this->assertRow(['order_count' => 1]);
        $this->assertNull($this->row('other-company.example'));
    }

    #[Test]
    public function a_small_single_buyer_domain_is_left_out(): void
    {
        $this->order('buyer@under-limit.example', '499.99');
        $this->order('buyer@at-limit.example', '500.00');

        $this->assertNull($this->row('under-limit.example'));
        $this->assertSame('500.00', $this->row('at-limit.example')['total_inc_vat'] ?? null);
    }

    #[Test]
    public function a_failing_cast_never_prints_a_left_out_domain(): void
    {
        $this->order('buyer@under-limit.example', '499.99');

        $count = $this->db()->scalar(
            "SELECT count(*) FROM catalog.business_domains_view WHERE domain LIKE 'under-limit.%' AND domain::integer = 0",
        );

        $this->assertSame(0, $count);
    }

    #[Test]
    public function a_small_domain_with_two_buyers_is_shown(): void
    {
        $this->order('first.buyer@' . self::DOMAIN, '10.00');
        $this->order('second.buyer@' . self::DOMAIN, '10.00');

        $this->assertRow(['total_inc_vat' => '20.00', 'buyer_count' => 2]);
    }

    /** @param array<string, mixed> $expected */
    private function assertRow(array $expected): void
    {
        $row = $this->row(self::DOMAIN);

        $this->assertNotNull($row);
        $this->assertSame($expected, \array_intersect_key($row, $expected));
    }

    /** @return array<string, mixed>|null */
    private function row(string $domain): ?array
    {
        $row = $this->db()->selectOne('SELECT * FROM catalog.business_domains_view WHERE domain = ?', [$domain]);

        return $row === null ? null : (array) $row;
    }

    private function ordersViewClass(int $orderId): mixed
    {
        return $this->db()->scalar('SELECT buyer_class FROM catalog.orders_view WHERE external_id = ?', [$orderId]);
    }

    private function customer(string $email): int
    {
        $externalId = $this->nextExternalId++;
        $this->db()->table('shopwired.customers')->insert([
            'id' => (string) Str::uuid(),
            'external_id' => $externalId,
            'email' => $email,
            'first_name' => 'Test',
            'last_name' => 'Customer',
            'shopwired_created_at' => '2024-01-01 10:00:00+00',
            'created_at' => '2024-01-01 10:00:00+00',
            'updated_at' => '2024-01-01 10:00:00+00',
        ]);

        return $externalId;
    }

    private function order(
        string $billingEmail,
        string $total,
        string $placedAt = '2024-03-01 10:00:00+00',
        int $customerId = self::GUEST,
        string $status = 'processing',
    ): int {
        $externalId = $this->nextExternalId++;
        $this->db()->table('shopwired.orders')->insert([
            'id' => (string) Str::uuid(),
            'external_id' => $externalId,
            'reference' => $externalId,
            'total' => $total,
            'sub_total_net' => $total,
            'shipping_total_net' => '0.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => $status,
            'customer_id' => $customerId,
            'customer_type' => 1,
            'billing_name' => 'Test Buyer',
            'billing_email' => $billingEmail,
            'billing_address_line1' => '1 Test Street',
            'billing_city' => 'Testville',
            'billing_postcode' => 'TE1 1ST',
            'billing_country' => 'United Kingdom',
            'delivery_name' => 'Test Buyer',
            'delivery_email' => $billingEmail,
            'delivery_address_line1' => '1 Test Street',
            'delivery_city' => 'Testville',
            'delivery_postcode' => 'TE1 1ST',
            'delivery_country' => 'United Kingdom',
            'shipping_charge_net' => '0.000000',
            'payment_method' => 'card',
            'order_placed_at' => $placedAt,
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ]);

        return $externalId;
    }

    private function line(int $orderId, string $sku, int $quantity, string $total, string $title = 'Widget'): void
    {
        $this->db()->table('shopwired.order_products')->insert([
            'id' => (string) Str::uuid(),
            'order_id' => $this->db()->table('shopwired.orders')->where('external_id', $orderId)->value('id'),
            'order_external_id' => $orderId,
            'external_id' => $this->nextExternalId++,
            'title' => $title,
            'sku' => $sku,
            'price' => $total,
            'price_vat' => '0.000000',
            'total' => $total,
            'total_vat' => '0.000000',
            'original_price' => $total,
            'cost_price' => '0.000000',
            'quantity' => $quantity,
            'created_at' => '2024-03-01 10:00:00+00',
            'updated_at' => '2024-03-01 10:00:00+00',
        ]);
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        self::assertInstanceOf(Connection::class, $db);

        return $db;
    }
}
