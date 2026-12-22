<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class BuyerClassViewTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    private const int GUEST = 0;

    /** The private rules' domains come from the environment; these stand in for them. */
    private const string STAFF_DOMAIN = 'alzproducts.co.uk';

    private const string CARE_HOME_GROUP_DOMAIN = 'brightwaterhomes.example';

    private const string TRADE_DOMAIN = 'resellerco.example';

    private const string TRADE_DOMAIN_CONTAINING_CARE = 'careresellers.example';

    private int $nextExternalId = 2_147_400_000;

    protected function setUp(): void
    {
        parent::setUp();

        // intentional: the migration seeds these from the environment, which a test database may not have set.
        $this->db()->table('catalog.buyer_class_rules')->insertOrIgnore([
            ['pattern' => self::STAFF_DOMAIN, 'match_type' => 'exact', 'buyer_class' => 'staff', 'priority' => 10],
            ['pattern' => self::CARE_HOME_GROUP_DOMAIN, 'match_type' => 'exact', 'buyer_class' => 'care_home', 'priority' => 50],
            ['pattern' => self::TRADE_DOMAIN, 'match_type' => 'exact', 'buyer_class' => 'trade', 'priority' => 55],
            ['pattern' => self::TRADE_DOMAIN_CONTAINING_CARE, 'match_type' => 'exact', 'buyer_class' => 'trade', 'priority' => 55],
        ]);
    }

    /** @return array<string, array{string, string}> */
    public static function emails(): array
    {
        return [
            'nhs.net' => ['ward.manager@nhs.net', 'nhs'],
            'nhs.uk trust subdomain' => ['purchasing@leedsth.nhs.uk', 'nhs'],
            'council gov.uk subdomain' => ['buyer@kent.gov.uk', 'government'],
            'sch.uk school' => ['office@stmarys.kent.sch.uk', 'school'],
            'named care group' => ['home.manager@' . self::CARE_HOME_GROUP_DOMAIN, 'care_home'],
            'domain containing care' => ['admin@sunnysidecarehomes.co.uk', 'care_home'],
            'gmail.com' => ['someone@gmail.com', 'personal'],
            'unlisted company' => ['accounts@acme-widgets.co.uk', 'business'],
            'staff' => ['sales@' . self::STAFF_DOMAIN, 'staff'],
            'prefix freemail' => ['someone@hotmail.co.uk', 'personal'],
            'gov.uk lookalike' => ['buyer@notgov.uk', 'business'],
            'nhs.uk lookalike' => ['buyer@fakenhs.uk', 'business'],
            'mixed case and padding' => ['  Ward@NHS.NET ', 'nhs'],
            'bare llyw.cymru' => ['enquiries@llyw.cymru', 'government'],
        ];
    }

    #[Test]
    #[DataProvider('emails')]
    public function an_orders_billing_email_gives_its_buyer_class(string $email, string $class): void
    {
        $order = $this->order($email, self::GUEST);

        $this->assertSame($class, $this->orderClass($order));
    }

    #[Test]
    public function a_staff_billed_order_takes_its_linked_customers_class(): void
    {
        $customer = $this->customer('procurement@hackney.gov.uk');

        $this->assertSame('government', $this->orderClass($this->order('sales@' . self::STAFF_DOMAIN, $customer)));
        $this->assertSame('staff', $this->orderClass($this->order('sales@' . self::STAFF_DOMAIN, self::GUEST)));
    }

    #[Test]
    public function an_unusable_billing_email_takes_its_linked_customers_class(): void
    {
        $customer = $this->customer('procurement@hackney.gov.uk');

        $this->assertSame('government', $this->orderClass($this->order('', $customer)));
    }

    #[Test]
    public function a_staff_billed_order_whose_customer_has_no_usable_email_stays_staff(): void
    {
        $customer = $this->customer('not-an-email');

        $this->assertSame('staff', $this->orderClass($this->order('sales@' . self::STAFF_DOMAIN, $customer)));
    }

    #[Test]
    public function a_classified_billing_email_ignores_the_linked_customer(): void
    {
        $customer = $this->customer('procurement@hackney.gov.uk');

        $this->assertSame('personal', $this->orderClass($this->order('someone@gmail.com', $customer)));
    }

    /** @return array<string, array{string}> */
    public static function unusableEmails(): array
    {
        return [
            'empty' => [''],
            'no at sign' => ['ward.manager.nhs.net'],
            'no domain dot' => ['someone@localhost'],
            'two at signs' => ['a@b@nhs.net'],
        ];
    }

    #[Test]
    #[DataProvider('unusableEmails')]
    public function an_unusable_billing_email_with_no_linked_customer_is_unknown(string $email): void
    {
        $this->assertSame('unknown', $this->orderClass($this->order($email, self::GUEST)));
    }

    #[Test]
    #[DataProvider('emails')]
    public function a_customers_own_email_gives_its_buyer_class(string $email, string $class): void
    {
        $customer = $this->customer($email);

        $this->assertSame($class, $this->db()->scalar(
            'SELECT buyer_class FROM catalog.customers_view WHERE external_id = ?',
            [$customer],
        ));
    }

    #[Test]
    public function an_order_at_a_trade_domain_is_classed_trade(): void
    {
        $this->assertSame('trade', $this->orderClass($this->order('buying@' . self::TRADE_DOMAIN, self::GUEST)));
    }

    #[Test]
    public function a_customer_at_a_trade_domain_is_classed_trade(): void
    {
        $customer = $this->customer('buying@' . self::TRADE_DOMAIN);

        $this->assertSame('trade', $this->db()->scalar(
            'SELECT buyer_class FROM catalog.customers_view WHERE external_id = ?',
            [$customer],
        ));
    }

    #[Test]
    public function a_trade_domain_containing_care_is_classed_trade(): void
    {
        $order = $this->order('buying@' . self::TRADE_DOMAIN_CONTAINING_CARE, self::GUEST);

        $this->assertSame('trade', $this->orderClass($order));
    }

    #[Test]
    public function the_added_domain_rules_give_their_class(): void
    {
        $expected = [
            ...\array_fill_keys([
                'virgin.net', 'onetel.com', 'freeuk.com', 'madasafish.com', 'manx.net', 'phonecoop.coop', 'clara.co.uk',
                'tinyworld.co.uk', 'doctors.org.uk', 'xtra.co.nz', 'bigpond.com', 'email.com',
            ], 'personal'),
            ...\array_fill_keys(['gov.gg', 'gov.im', 'health.gov.gg', 'treasury.gov.im'], 'government'),
            'alzpoducts.co.uk' => 'staff',
        ];

        $actual = [];
        foreach (\array_keys($expected) as $domain) {
            $actual[$domain] = $this->db()->scalar('SELECT catalog.buyer_class_for_email(?)', ['someone@' . $domain]);
        }

        $this->assertSame($expected, $actual);
    }

    #[Test]
    public function a_new_rule_changes_an_existing_orders_class(): void
    {
        $order = $this->order('accounts@acme-widgets.co.uk', self::GUEST);
        $this->assertSame('business', $this->orderClass($order));

        $this->db()->table('catalog.buyer_class_rules')->insert([
            'pattern' => 'acme-widgets.co.uk',
            'match_type' => 'exact',
            'buyer_class' => 'care_home',
            'priority' => 50,
        ]);

        $this->assertSame('care_home', $this->orderClass($order));
    }

    #[Test]
    public function the_agent_read_role_reads_buyer_class_but_no_email_or_name_column(): void
    {
        $customer = $this->customer('procurement@hackney.gov.uk');
        $order = $this->order('sales@' . self::STAFF_DOMAIN, $customer);

        $this->db()->statement('GRANT agent_readonly TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE agent_readonly');
        $orderClass = $this->orderClass($order);
        $customerClass = $this->db()->scalar(
            'SELECT buyer_class FROM catalog.customers_view WHERE external_id = ?',
            [$customer],
        );
        $this->db()->statement('RESET ROLE');

        $this->assertSame(['government', 'government'], [$orderClass, $customerClass]);
        $this->assertSame([], $this->readableColumns('orders_view', ['billing_email', 'billing_name', 'reference']));
        $this->assertSame([], $this->readableColumns('customers_view', ['email', 'first_name', 'last_name']));
    }

    #[Test]
    public function execute_on_the_classifier_is_held_by_the_owner_the_api_roles_and_the_agent_read_role_only(): void
    {
        $grantees = \array_column($this->db()->select(
            "SELECT DISTINCT CASE WHEN a.grantee = 0 THEN 'PUBLIC' ELSE pg_get_userbyid(a.grantee) END AS grantee
             FROM pg_proc p, aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
             WHERE p.oid = 'catalog.buyer_class_for_email(text)'::regprocedure AND a.privilege_type = 'EXECUTE'
             ORDER BY 1",
        ), 'grantee');

        $this->assertSame(['agent_readonly', 'authenticated', 'postgres', 'service_role'], $grantees);
    }

    /**
     * @param list<string> $columns
     * @return list<string>
     */
    private function readableColumns(string $view, array $columns): array
    {
        return \array_values(\array_filter(
            $columns,
            fn(string $column): bool => (bool) $this->db()->scalar(
                "SELECT has_column_privilege('agent_readonly', ?, ?, 'SELECT')",
                ['catalog.' . $view, $column],
            ),
        ));
    }

    private function orderClass(int $externalId): mixed
    {
        return $this->db()->scalar('SELECT buyer_class FROM catalog.orders_view WHERE external_id = ?', [$externalId]);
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
            'shopwired_created_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $externalId;
    }

    private function order(string $billingEmail, int $customerId): int
    {
        $externalId = $this->nextExternalId++;
        $this->db()->table('shopwired.orders')->insert([
            'id' => (string) Str::uuid(),
            'external_id' => $externalId,
            'reference' => $externalId,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => 'processing',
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
            'order_placed_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $externalId;
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        self::assertInstanceOf(Connection::class, $db);

        return $db;
    }
}
