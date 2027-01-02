<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\OrderRefund;

use App\Application\OrderRefund\DTOs\RefundReceiptDTO;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Infrastructure\QuickBooks\Mappers\QuickBooksDocumentPayload;
use App\Infrastructure\QuickBooks\Mappers\QuickBooksRefundReceiptMapper;
use App\Infrastructure\QuickBooks\QuickBooksSaleLineReader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use QuickBooksOnline\API\Data\IPPRefundReceipt;
use Tests\Feature\Concerns\MakesStaffRefunds;
use Tests\Fixtures\OrderRefund\FakeLinnworksRefunds;
use Tests\TestCase;

#[CoversNothing]
final class RefundReceiptTest extends TestCase
{
    use DatabaseTransactions;
    use MakesStaffRefunds;

    private int $nextNumOrderId = 910400000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefunds();
    }

    /**
     * @return iterable<string, array{string, string, int, string}> VAT rate, shipping net of £6.00, VAT pence of the £19.95 goods, shipping VAT code
     */
    public static function rates(): iterable
    {
        yield 'standard goods and shipping' => ['20', '5.00', 333, 'vat-20'];
        yield 'zero-rated goods, standard shipping' => ['0', '5.00', 0, 'vat-20'];
        yield 'standard goods, zero-rated shipping' => ['20', '6.00', 333, 'vat-0'];
    }

    #[Test]
    #[DataProvider('rates')]
    public function the_receipts_total_and_vat_equal_the_refunds_for_goods_and_shipping(string $goodsRate, string $shippingNet, int $goodsVat, string $shippingCode): void
    {
        $this->chargeShipping('6.00', $shippingNet);
        $this->linnworks->book(self::REFUND, $this->linnworksOrderId, [
            FakeLinnworksRefunds::goods(1995, $this->orderLine('SKU-A', $goodsRate)),
            FakeLinnworksRefunds::shipping(600),
        ]);
        $this->start();
        $this->runJobs();

        $shippingVat = $shippingCode === 'vat-20' ? 100 : 0;
        $receipt = $this->postedReceipt();
        $lines = self::lines($receipt);
        self::assertSame((string) self::REFUND, $receipt->DocNumber);
        self::assertSame('TaxInclusive', QuickBooksSaleLineReader::field($receipt->GlobalTaxCalculation, 'value'));
        self::assertSame(
            [
                ['item-SKU-A', $goodsRate === '20' ? 'vat-20' : 'vat-0', 1995, $goodsVat],
                [QuickBooksDocumentPayload::SHIPPING_ITEM_ID, $shippingCode, 600, $shippingVat],
            ],
            $lines,
        );
        self::assertSame([2595, $goodsVat + $shippingVat], [\array_sum(\array_column($lines, 2)), \array_sum(\array_column($lines, 3))]);
        self::assertSame([], $this->failedSteps());
    }

    #[Test]
    public function the_customer_payment_method_and_deposit_account_come_from_the_sale(): void
    {
        $this->bookRefund();
        $this->start();
        $this->runJobs();

        $receipt = $this->postedReceipt();
        self::assertSame(
            ['customer-1', 'method-1', 'account-1'],
            \array_map(QuickBooksSaleLineReader::text(...), [$receipt->CustomerRef, $receipt->PaymentMethodRef, $receipt->DepositToAccountRef]),
        );
    }

    #[Test]
    public function rates_linnworks_lacks_come_from_the_original_sale(): void
    {
        $this->receipts->sale = self::sale(['item-SKU-A' => 'vat-20'], 'vat-0');
        $this->linnworks->book(self::REFUND, $this->linnworksOrderId, [
            FakeLinnworksRefunds::goods(1200, $this->orderLine('SKU-A', '5')),
            FakeLinnworksRefunds::shipping(300),
        ]);
        $this->start();
        $this->runJobs();

        self::assertSame(
            [['item-SKU-A', 'vat-20', 1200, 200], [QuickBooksDocumentPayload::SHIPPING_ITEM_ID, 'vat-0', 300, 0]],
            self::lines($this->postedReceipt()),
        );
    }

    #[Test]
    public function with_no_rate_anywhere_only_the_receipt_fails(): void
    {
        $this->linnworks->book(self::REFUND, $this->linnworksOrderId, [FakeLinnworksRefunds::goods(1200, $this->orderLine('SKU-A', '5'))]);
        $this->start();
        $this->runJobs();

        self::assertSame(['made', ['receipt']], [$this->state(), $this->failedSteps()]);
        self::assertSame([], $this->receipts->created);
        self::assertCount(1, $this->shopwired->statusPosts);
    }

    #[Test]
    public function a_receipt_quickbooks_gives_other_vat_is_listed(): void
    {
        $this->receipts->answer = new RefundReceiptDTO(PenceAmount::fromPence(1995), PenceAmount::fromPence(0));
        $this->bookRefund();
        $this->start();
        $this->runJobs();

        self::assertSame(['receipt'], $this->failedSteps());
        self::assertCount(1, $this->receipts->created);
    }

    private function chargeShipping(string $gross, string $net): void
    {
        DB::table('linnworks.orders')->where('linnworks_order_id', $this->linnworksOrderId)->update(['postage_cost' => $gross, 'postage_cost_ex_tax' => $net]);
    }

    private function postedReceipt(): IPPRefundReceipt
    {
        self::assertCount(1, $this->receipts->created);

        return QuickBooksRefundReceiptMapper::toEntity($this->receipts->created[0]);
    }

    /**
     * @return list<array{string|null, string|null, int, int}> item, VAT code, gross pence and VAT pence of each line
     */
    private static function lines(IPPRefundReceipt $receipt): array
    {
        $field = QuickBooksSaleLineReader::field(...);
        $lines = $field($receipt, 'Line');
        $pence = static fn(mixed $pounds): int => (int) \round((float) (string) QuickBooksSaleLineReader::text($pounds) * 100);

        return \array_map(static function (mixed $line) use ($field, $pence): array {
            $detail = $field($line, 'SalesItemLineDetail');
            $gross = $pence($field($detail, 'TaxInclusiveAmt'));

            return [
                QuickBooksSaleLineReader::text($field($detail, 'ItemRef')),
                QuickBooksSaleLineReader::text($field($detail, 'TaxCodeRef')),
                $gross,
                $gross - $pence($field($line, 'Amount')),
            ];
        }, \is_array($lines) ? \array_values($lines) : [$lines]);
    }

    #[Test]
    public function a_receipt_found_on_a_retry_has_its_vat_checked(): void
    {
        $this->receipts->receipts[(string) self::REFUND] = new RefundReceiptDTO(PenceAmount::fromPence(1995), PenceAmount::fromPence(0));
        $this->bookRefund();
        $this->start();
        $this->runJobs();

        self::assertSame(['receipt'], $this->failedSteps());
    }

    #[Test]
    public function vat_rounded_across_two_lines_of_one_rate_is_accepted(): void
    {
        $this->receipts->answer = new RefundReceiptDTO(PenceAmount::fromPence(3990), PenceAmount::fromPence(665));
        $this->linnworks->book(self::REFUND, $this->linnworksOrderId, [
            FakeLinnworksRefunds::goods(1995, $this->orderLine('SKU-A', '20')),
            FakeLinnworksRefunds::goods(1995, $this->orderLine('SKU-B', '20')),
        ]);
        $this->start();
        $this->runJobs();

        self::assertSame([], $this->failedSteps());
    }

    #[Test]
    public function a_receipt_staff_made_because_no_rate_is_known_is_accepted(): void
    {
        $this->receipts->receipts[(string) self::REFUND] = new RefundReceiptDTO(PenceAmount::fromPence(1200), PenceAmount::fromPence(200));
        $this->linnworks->book(self::REFUND, $this->linnworksOrderId, [FakeLinnworksRefunds::goods(1200, $this->orderLine('SKU-A', '5'))]);
        $this->start();
        $this->runJobs();

        self::assertSame([], $this->failedSteps());
    }
}
