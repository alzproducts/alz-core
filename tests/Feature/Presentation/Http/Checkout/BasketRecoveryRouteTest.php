<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Checkout;

use App\Infrastructure\Ingest\Checkout\Repositories\BasketRecoveryQueryRepository;
use App\Presentation\Http\Checkout\Controllers\BasketRecoveryController;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(BasketRecoveryController::class)]
#[CoversClass(BasketRecoveryQueryRepository::class)]
final class BasketRecoveryRouteTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;
    use SendsRoleTokens;

    private const string URL = '/api/checkout/basket-recovery';

    private const int ORDER_ID = 2_100_006_001;

    private const int REFERENCE = 5_106_001;

    private const string IP_ADDRESS = '198.51.100.87';

    private const string GIFT = 'PROCESSING WARNING ORDER CONTAINS GIFT NOTE';

    private const string DELIVERY = 'Dispatch 21/12/2026 for delivery 22/12/2026 (SW)';

    private const string VAT = 'VAT relief form completed at checkout by Ada Example, recovered by alz-core';

    private int $nextNumOrderId = 906_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
        $this->loseAllThreeDetails();
    }

    #[Test]
    public function basket_recovery_drops_an_order_linnworks_has_the_details_for(): void
    {
        $this->linnworksOrderWithNotes(['Packed by hand', self::GIFT, self::DELIVERY, self::VAT]);

        self::assertSame([], $this->listed());
        self::assertSame([(string) self::REFERENCE], $this->listed('?only_needs_update=false'));
    }

    #[Test]
    public function basket_recovery_drops_an_order_whose_split_parts_hold_the_details_between_them(): void
    {
        $original = $this->linnworksOrderWithNotes([self::GIFT, self::DELIVERY]);
        $piece = $this->linnworksOrder(null, 'PIECE');
        $this->relation(self::SPLIT, $original, $piece);
        $this->setNotes($piece, [self::VAT]);

        self::assertSame([], $this->listed());
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function notesLackingADetail(): array
    {
        return [
            'gift note' => [[self::DELIVERY, self::VAT]],
            'delivery date' => [[self::GIFT, self::VAT]],
            'VAT form' => [[self::GIFT, self::DELIVERY]],
            'everything' => [[]],
        ];
    }

    /**
     * @param list<string> $notes
     */
    #[Test]
    #[DataProvider('notesLackingADetail')]
    public function basket_recovery_keeps_an_order_linnworks_lacks_a_detail_for(array $notes): void
    {
        $this->linnworksOrderWithNotes($notes);

        self::assertSame([(string) self::REFERENCE], $this->listed());
    }

    #[Test]
    public function basket_recovery_keeps_an_order_whose_details_are_only_on_a_cancelled_linnworks_order(): void
    {
        $cancelled = $this->linnworksOrderWithNotes([self::GIFT, self::DELIVERY, self::VAT]);
        DB::table('linnworks.orders')->where('linnworks_order_id', $cancelled)->update(['is_cancelled' => true]);

        self::assertSame([(string) self::REFERENCE], $this->listed());
    }

    #[Test]
    public function basket_recovery_keeps_an_order_whose_details_are_only_on_its_resend(): void
    {
        $original = $this->linnworksOrderWithNotes([]);
        $resend = $this->linnworksOrder(null, 'RESEND');
        $this->relation(self::RESEND, $original, $resend);
        $this->setNotes($resend, [self::GIFT, self::DELIVERY, self::VAT]);

        self::assertSame([(string) self::REFERENCE], $this->listed());
    }

    #[Test]
    public function basket_recovery_keeps_two_orders_for_one_basket_until_linnworks_has_the_details_for_both(): void
    {
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, CarbonImmutable::now()->subMinutes(50));
        $this->linnworksOrderWithNotes([self::GIFT, self::DELIVERY, self::VAT]);
        $second = $this->linnworksOrder((string) (self::ORDER_ID + 1), 'A' . (self::REFERENCE + 1));
        $both = self::REFERENCE . ', ' . (self::REFERENCE + 1);

        self::assertSame([$both], $this->listed());

        $this->setNotes($second, [self::GIFT, self::DELIVERY, self::VAT]);

        self::assertSame([], $this->listed());
    }

    #[Test]
    public function basket_recovery_keeps_an_order_linnworks_does_not_have(): void
    {
        self::assertSame([(string) self::REFERENCE], $this->listed());
    }

    #[Test]
    public function basket_recovery_keeps_an_order_after_a_later_basket_from_the_same_address(): void
    {
        $this->logBasket('25.00', CarbonImmutable::now()->subMinutes(10), deliveryDate: '2026-12-30');

        self::assertSame([(string) self::REFERENCE], $this->listed());
    }

    #[Test]
    public function basket_recovery_lists_each_order_from_one_address(): void
    {
        $this->logBasket('25.00', CarbonImmutable::now()->subMinutes(20), giftNote: 'Get well soon');
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, CarbonImmutable::now()->subMinutes(15), '25.00');

        self::assertSame([
            [
                'order_number' => (string) (self::REFERENCE + 1),
                'gift_note' => 'Get well soon',
                'match_count' => 1,
            ],
            [
                'order_number' => (string) self::REFERENCE,
                'gift_note' => 'Happy birthday',
                'match_count' => 1,
            ],
        ], $this->rows());
    }

    #[Test]
    public function basket_recovery_uses_the_newest_basket_that_fits_the_order(): void
    {
        $this->logBasket('10.00', CarbonImmutable::now()->subMinutes(62), giftNote: 'Happy anniversary');
        $this->logBasket('10.00', CarbonImmutable::now()->subMinutes(30), giftNote: 'Logged after the order');

        self::assertSame([
            [
                'order_number' => (string) self::REFERENCE,
                'gift_note' => 'Happy anniversary',
                'match_count' => 1,
            ],
        ], $this->rows());
    }

    #[Test]
    public function basket_recovery_groups_two_orders_that_fit_one_basket(): void
    {
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, CarbonImmutable::now()->subMinutes(50));

        self::assertSame([
            [
                'order_number' => self::REFERENCE . ', ' . (self::REFERENCE + 1),
                'gift_note' => 'Happy birthday',
                'match_count' => 2,
            ],
        ], $this->rows());
    }

    #[Test]
    public function basket_recovery_uses_the_later_of_two_baskets_logged_in_the_same_second(): void
    {
        $loggedAt = CarbonImmutable::now()->subMinutes(62);
        $this->logBasket('10.00', $loggedAt, giftNote: 'Second try', id: '019b0000-0000-7000-8000-000000000002');
        $this->logBasket('10.00', $loggedAt, giftNote: 'First try', id: '019b0000-0000-7000-8000-000000000001');

        self::assertSame(['Second try'], \array_column($this->rows(), 'gift_note'));
    }

    #[Test]
    public function basket_recovery_still_lists_other_orders_when_one_has_an_invalid_ip_address(): void
    {
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, CarbonImmutable::now()->subMinutes(50));
        DB::table('shopwired.orders')->where('external_id', self::ORDER_ID + 1)
            ->update(['customer_device_info' => '{"ipAddress":"999.1.1.1"}']);

        self::assertSame([(string) self::REFERENCE], $this->listed());
    }

    private function loseAllThreeDetails(): void
    {
        $placedAt = CarbonImmutable::now()->subHour();
        $this->placeOrder(self::ORDER_ID, self::REFERENCE, $placedAt);
        $this->logBasket(
            '10.00',
            $placedAt->subMinutes(5),
            giftNote: 'Happy birthday',
            deliveryDate: '2026-12-22',
            vatRelief: '{"eligible":true,"name":"Ada Example","condition":"Arthritis"}',
        );
    }

    private function logBasket(
        string $total,
        CarbonImmutable $loggedAt,
        ?string $giftNote = null,
        ?string $deliveryDate = null,
        ?string $vatRelief = null,
        ?string $id = null,
    ): void {
        DB::table('checkout.basket_snapshots')->insert([
            'id' => $id ?? (string) Str::uuid7(),
            'ip_address' => self::IP_ADDRESS,
            'user_agent' => 'test',
            'basket_total' => $total,
            'gift_note' => $giftNote,
            'delivery_date' => $deliveryDate,
            'vat_relief' => $vatRelief,
            'created_at' => $loggedAt->toIso8601String(),
        ]);
    }

    private function placeOrder(int $externalId, int $reference, CarbonImmutable $placedAt, string $total = '10.00'): void
    {
        $this->shopwiredOrder($externalId, $reference, placedAt: $placedAt->toIso8601String());
        DB::table('shopwired.orders')->where('external_id', $externalId)
            ->update(['total' => $total, 'customer_device_info' => '{"ipAddress":"' . self::IP_ADDRESS . '"}']);
    }

    /**
     * @param list<string> $notes
     */
    private function linnworksOrderWithNotes(array $notes): string
    {
        $id = $this->linnworksOrder((string) self::ORDER_ID, 'A' . self::REFERENCE);
        $this->setNotes($id, $notes);

        return $id;
    }

    /**
     * @param list<string> $notes
     */
    private function setNotes(string $linnworksOrderId, array $notes): void
    {
        DB::table('linnworks.orders')->where('linnworks_order_id', $linnworksOrderId)->update([
            'notes' => \json_encode(\array_map(static fn(string $note): array => ['note' => $note], $notes), JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return list<string> this test's entry when the page lists it
     */
    private function listed(string $query = ''): array
    {
        return \array_column($this->rows($query), 'order_number');
    }

    /**
     * @return list<array{order_number: string, gift_note: ?string, match_count: int}> this test's rows, in page order
     */
    private function rows(string $query = ''): array
    {
        $response = $this->asRole('admin')->getJson(self::URL . $query)->assertOk();

        /** @var list<array{order_number: string, gift_note: ?string, match_count: int}> $rows */
        $rows = $response->json('data');

        return \array_values(\array_map(
            static fn(array $row): array => [
                'order_number' => $row['order_number'],
                'gift_note' => $row['gift_note'],
                'match_count' => $row['match_count'],
            ],
            \array_filter($rows, static fn(array $row): bool => \array_intersect(
                \explode(', ', $row['order_number']),
                [(string) self::REFERENCE, (string) (self::REFERENCE + 1)],
            ) !== []),
        ));
    }
}
