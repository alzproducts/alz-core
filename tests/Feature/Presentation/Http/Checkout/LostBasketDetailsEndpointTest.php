<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Checkout;

use App\Application\Checkout\Services\LostBasketDetailsService;
use App\Application\Checkout\UseCases\GetLostBasketDetailsUseCase;
use App\Infrastructure\Ingest\Checkout\Repositories\OrderCheckoutRecordQueryRepository;
use App\Presentation\Http\Checkout\Controllers\LostBasketDetailsController;
use App\Presentation\Http\Checkout\Resources\LostBasketDetailsResource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\TestCase;

#[CoversClass(LostBasketDetailsController::class)]
#[CoversClass(LostBasketDetailsResource::class)]
#[CoversClass(GetLostBasketDetailsUseCase::class)]
#[CoversClass(LostBasketDetailsService::class)]
#[CoversClass(OrderCheckoutRecordQueryRepository::class)]
final class LostBasketDetailsEndpointTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    private const string BEARER = 'fake-alz-connect-bearer';

    private const string CALLER_IP = '203.0.113.10';

    private const string CUSTOMER_IP = '198.51.100.77';

    private const string OTHER_CUSTOMER_IP = '198.51.100.78';

    private const int ORDER_ID = 2_100_005_001;

    private const int REFERENCE = 5_105_001;

    private const string GIFT_NOTE = 'Happy birthday Grandma';

    private const array VAT_FORM = [
        'eligible' => true,
        'name' => 'Ada Example',
        'address' => '7 Private Lane',
        'condition' => 'Arthritis',
    ];

    private const array NOTHING = ['gift_note' => null, 'delivery_date' => null, 'vat_relief_name' => null];

    private int $nextNumOrderId = 905_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config(['service-callers.alz_connect' => [
            'token_sha256' => \hash('sha256', self::BEARER),
            'allowed_ips' => self::CALLER_IP,
        ]]);
    }

    #[Test]
    public function returns_the_details_an_order_lost(): void
    {
        $this->placeOrder();
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE, deliveryDate: '2026-11-05', vatRelief: self::VAT_FORM);

        $this->assertAnswer([
            'status' => 'found',
            'gift_note' => self::GIFT_NOTE,
            'delivery_date' => '2026-11-05',
            'vat_relief_name' => 'Ada Example',
        ]);
    }

    #[Test]
    public function never_returns_the_condition_or_address(): void
    {
        $this->placeOrder();
        $this->logBasket('09:50', vatRelief: self::VAT_FORM);

        $body = (string) $this->lookUp()->assertOk()->assertJsonPath('data.vat_relief_name', 'Ada Example')->getContent();

        self::assertStringNotContainsString('Arthritis', $body);
        self::assertStringNotContainsString('Private Lane', $body);
    }

    /**
     * @return array<string, array{array<string, string>, array<string, string|null>}>
     */
    public static function detailsTheOrderKept(): array
    {
        $all = ['status' => 'found', 'gift_note' => self::GIFT_NOTE, 'delivery_date' => '2026-11-05', 'vat_relief_name' => 'Ada Example'];

        return [
            'gift note' => [['comments' => '*> Gift Message: hello'], ['gift_note' => null] + $all],
            'delivery date' => [['delivery_date' => '2026-11-06'], ['delivery_date' => null] + $all],
            'VAT form' => [['comments' => '*> VAT Relief: Ada Example'], ['vat_relief_name' => null] + $all],
            'all three' => [
                ['comments' => '*> Gift Message: hello *> VAT Relief: Ada Example', 'delivery_date' => '2026-11-06'],
                ['status' => 'none'] + self::NOTHING,
            ],
        ];
    }

    /**
     * @param array<string, string> $kept
     * @param array<string, string|null> $expected
     */
    #[Test]
    #[DataProvider('detailsTheOrderKept')]
    public function returns_only_the_details_the_order_lacks(array $kept, array $expected): void
    {
        $this->placeOrder(state: $kept);
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE, deliveryDate: '2026-11-05', vatRelief: self::VAT_FORM);

        $this->assertAnswer($expected);
    }

    #[Test]
    public function later_basket_without_details_wins(): void
    {
        $this->placeOrder();
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE);
        $this->logBasket('09:55');

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
    }

    #[Test]
    public function two_orders_for_one_basket_are_unsure(): void
    {
        $this->placeOrder();
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, '10:05');
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE, deliveryDate: '2026-11-05', vatRelief: self::VAT_FORM);

        $this->assertAnswer(['status' => 'unsure'] + self::NOTHING);
        $this->assertAnswer(['status' => 'unsure'] + self::NOTHING, self::ORDER_ID + 1);
    }

    #[Test]
    public function shared_basket_without_details_is_none(): void
    {
        $this->placeOrder();
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, '10:05');
        $this->logBasket('09:50');

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
        $this->assertAnswer(['status' => 'none'] + self::NOTHING, self::ORDER_ID + 1);
    }

    #[Test]
    public function shared_basket_is_none_for_the_order_that_kept_its_details(): void
    {
        $this->placeTwoOrdersOneKeepingTheGiftNote();

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
    }

    #[Test]
    public function shared_basket_is_unsure_for_the_order_lacking_a_detail(): void
    {
        $this->placeTwoOrdersOneKeepingTheGiftNote();

        $this->assertAnswer(['status' => 'unsure'] + self::NOTHING, self::ORDER_ID + 1);
    }

    #[Test]
    public function shared_basket_date_is_none_when_the_comments_hold_a_day(): void
    {
        $this->placeOrder(state: ['comments' => '*> Delivery Date: 22-12-2026']);
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, '10:05');
        $this->logBasket('09:50', deliveryDate: '2026-12-23');

        $this->assertAnswer(['status' => 'none', 'delivery_date' => '2026-12-22'] + self::NOTHING);
        $this->assertAnswer(['status' => 'unsure'] + self::NOTHING, self::ORDER_ID + 1);
    }

    #[Test]
    public function stored_duplicates_of_one_reference_are_one_order(): void
    {
        $this->placeOrder();
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE, '10:05');
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE);

        $this->assertAnswer(['status' => 'found', 'gift_note' => self::GIFT_NOTE] + self::NOTHING);
    }

    #[Test]
    public function an_order_an_edit_replaced_still_makes_the_basket_unsure(): void
    {
        $this->placeOrder();
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, '10:05', ['lifecycle_status' => 'cancelled']);
        $this->placeOrder(self::ORDER_ID + 2, self::REFERENCE + 1, '10:05', ['total' => '12.000000']);
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE);

        $this->assertAnswer(['status' => 'unsure'] + self::NOTHING);
        $this->assertAnswer(['status' => 'unsure'] + self::NOTHING, self::ORDER_ID + 1);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function basketsThatDoNotFit(): array
    {
        return [
            'over 30 minutes before the order' => ['09:29', self::CUSTOMER_IP, '10.00'],
            'after the order' => ['10:01', self::CUSTOMER_IP, '10.00'],
            'another total' => ['09:50', self::CUSTOMER_IP, '10.01'],
            'another IP address' => ['09:50', self::OTHER_CUSTOMER_IP, '10.00'],
        ];
    }

    #[Test]
    #[DataProvider('basketsThatDoNotFit')]
    public function a_basket_that_does_not_fit_gives_no_details(string $loggedAt, string $ipAddress, string $total): void
    {
        $this->placeOrder();
        $this->logBasket($loggedAt, $ipAddress, $total, giftNote: self::GIFT_NOTE);

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
    }

    #[Test]
    public function an_order_without_a_usable_ip_address_fits_no_basket(): void
    {
        $this->placeOrder(state: ['customer_device_info' => '{"ipAddress":"999.1.1.1"}']);
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE);

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
    }

    /**
     * @return array<string, array{array<string, bool|string>}>
     */
    public static function incompleteForms(): array
    {
        return [
            'no condition' => [['eligible' => true, 'name' => 'Ada Example']],
            'blank condition' => [['eligible' => true, 'name' => 'Ada Example', 'condition' => ' ']],
            'no name' => [['eligible' => true, 'condition' => 'Arthritis']],
            'nothing filled in' => [['eligible' => true]],
            'not eligible' => [['eligible' => false, 'name' => 'Ada Example', 'condition' => 'Arthritis']],
        ];
    }

    /**
     * @param array<string, bool|string> $form
     */
    #[Test]
    #[DataProvider('incompleteForms')]
    public function vat_form_without_a_condition_is_incomplete(array $form): void
    {
        $this->placeOrder();
        $this->logBasket('09:50', vatRelief: $form);

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
    }

    /**
     * @return array<string, array{string, int, ?string}>
     */
    public static function basketMatches(): array
    {
        return [
            'found' => ['found', 1, null],
            'unsure' => ['unsure', 2, self::GIFT_NOTE],
            'none' => ['none', 0, null],
        ];
    }

    #[Test]
    #[DataProvider('basketMatches')]
    public function nominated_day_in_the_comments_is_used_first(string $status, int $ordersFittingTheBasket, ?string $basketGiftNote): void
    {
        $this->placeOrder(state: ['comments' => '*> Delivery Date: 22-12-2026 *> Leave in porch']);

        if ($ordersFittingTheBasket > 0) {
            $this->logBasket('09:50', giftNote: $basketGiftNote, deliveryDate: '2026-12-23');
        }

        if ($ordersFittingTheBasket > 1) {
            $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, '10:05');
        }

        $this->assertAnswer(['status' => $status, 'delivery_date' => '2026-12-22'] + self::NOTHING);
    }

    #[Test]
    public function an_impossible_date_in_the_comments_is_ignored(): void
    {
        $this->placeOrder(state: ['comments' => 'Delivery Date: 31-02-2026']);

        $this->assertAnswer(['status' => 'none'] + self::NOTHING);
    }

    #[Test]
    public function an_order_alz_core_has_not_stored_is_not_received(): void
    {
        $this->assertAnswer(['status' => 'order_not_received'] + self::NOTHING);
        $this->assertAnswer(['status' => 'order_not_received'] + self::NOTHING, 99_999_999_999);
    }

    #[Test]
    public function lost_basket_details_refuses_other_callers(): void
    {
        $this->lookUp(authorization: null)->assertUnauthorized();
        $this->lookUp(authorization: 'Bearer another-caller')->assertUnauthorized();
    }

    #[Test]
    public function logs_an_order_that_fits_a_basket_on_total_only(): void
    {
        $this->placeOrder();
        $this->logBasket('09:50', self::OTHER_CUSTOMER_IP, giftNote: self::GIFT_NOTE);

        $logged = $this->logsOfLookUp();

        self::assertCount(1, $logged);
        self::assertSame('info', $logged[0]->level);
        self::assertSame(['shopwired_order_id' => self::ORDER_ID], $logged[0]->context);
    }

    #[Test]
    public function an_order_that_fits_its_own_basket_is_not_logged(): void
    {
        $this->placeOrder();
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE);
        $this->logBasket('09:50', self::OTHER_CUSTOMER_IP);

        self::assertSame([], $this->logsOfLookUp());
    }

    #[Test]
    public function total_only_log_line_holds_no_customer_data(): void
    {
        $this->placeOrder(state: ['comments' => 'Leave in porch']);
        $this->logBasket('09:50', self::OTHER_CUSTOMER_IP, giftNote: self::GIFT_NOTE, vatRelief: self::VAT_FORM);

        $logged = $this->logsOfLookUp();
        self::assertCount(1, $logged);
        $line = $logged[0]->message . \json_encode($logged[0]->context, JSON_THROW_ON_ERROR);

        foreach ([self::CUSTOMER_IP, self::OTHER_CUSTOMER_IP, 'Test Buyer', 'Ada Example', self::GIFT_NOTE, 'Leave in porch'] as $customerData) {
            self::assertStringNotContainsString($customerData, $line);
        }
    }

    private function placeTwoOrdersOneKeepingTheGiftNote(): void
    {
        $this->placeOrder(state: ['comments' => '*> Gift Message: ' . self::GIFT_NOTE]);
        $this->placeOrder(self::ORDER_ID + 1, self::REFERENCE + 1, '10:05');
        $this->logBasket('09:50', giftNote: self::GIFT_NOTE);
    }

    /**
     * @param array<string, string> $state
     */
    private function placeOrder(
        int $externalId = self::ORDER_ID,
        int $reference = self::REFERENCE,
        string $placedAt = '10:00',
        array $state = [],
    ): void {
        $this->shopwiredOrder($externalId, $reference, placedAt: "2026-11-01 {$placedAt}:00+00");
        DB::table('shopwired.orders')->where('external_id', $externalId)->update($state + [
            'customer_device_info' => \json_encode(['ipAddress' => self::CUSTOMER_IP . ', 10.0.0.1'], JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @param array<string, bool|string>|null $vatRelief
     */
    private function logBasket(
        string $loggedAt,
        string $ipAddress = self::CUSTOMER_IP,
        string $total = '10.00',
        ?string $giftNote = null,
        ?string $deliveryDate = null,
        ?array $vatRelief = null,
    ): void {
        DB::table('checkout.basket_snapshots')->insert([
            'ip_address' => $ipAddress,
            'user_agent' => 'test',
            'basket_total' => $total,
            'gift_note' => $giftNote,
            'delivery_date' => $deliveryDate,
            'vat_relief' => $vatRelief === null ? null : \json_encode($vatRelief, JSON_THROW_ON_ERROR),
            'created_at' => "2026-11-01 {$loggedAt}:00+00",
        ]);
    }

    /**
     * @param array<string, string|null> $expected
     */
    private function assertAnswer(array $expected, int $orderId = self::ORDER_ID): void
    {
        $answer = $this->lookUp($orderId)->assertOk()->json('data');
        self::assertIsArray($answer);
        \ksort($expected);
        \ksort($answer);
        self::assertSame($expected, $answer);
    }

    /**
     * @return list<MessageLogged> the log lines naming an order
     */
    private function logsOfLookUp(): array
    {
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });
        $this->lookUp()->assertOk();

        return \array_values(\array_filter(
            $logged,
            static fn(MessageLogged $event): bool => \array_key_exists('shopwired_order_id', $event->context),
        ));
    }

    private function lookUp(int $orderId = self::ORDER_ID, ?string $authorization = 'Bearer ' . self::BEARER): TestResponse
    {
        $server = ['REMOTE_ADDR' => self::CALLER_IP, 'HTTP_ACCEPT' => 'application/json'];

        if ($authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $authorization;
        }

        return $this->call('GET', "/api/orders/{$orderId}/lost-basket-details", server: $server);
    }
}
