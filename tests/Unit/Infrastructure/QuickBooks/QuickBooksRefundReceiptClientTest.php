<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\QuickBooks;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\QuickBooks\Mappers\QuickBooksDocumentPayload;
use App\Infrastructure\QuickBooks\QuickBooksRefundReceiptClient;
use App\Infrastructure\QuickBooks\QuickBooksTransport;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use QuickBooksOnline\API\Facades\RefundReceipt;
use QuickBooksOnline\API\Facades\SalesReceipt;

#[CoversClass(QuickBooksRefundReceiptClient::class)]
#[Group('bypass-finals')]
final class QuickBooksRefundReceiptClientTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    #[Test]
    public function the_sale_gives_its_references_and_the_vat_code_of_each_item(): void
    {
        $sale = SalesReceipt::create([
            'CustomerRef' => ['value' => '5'],
            'PaymentMethodRef' => ['value' => '6'],
            'DepositToAccountRef' => ['value' => '7'],
            'ShipAddr' => ['Country' => 'Ireland'],
            'Line' => [self::line('40', '3'), self::line(QuickBooksDocumentPayload::SHIPPING_ITEM_ID, '4')],
        ]);

        $found = $this->client("SELECT * FROM SalesReceipt WHERE DocNumber IN ('123')", [$sale])
            ->findSale(new ApiKeyToken('access'), '123', self::deadline());

        $this->assertNotNull($found);
        $this->assertSame(['5', '6', '7', null, 'Ireland'], [$found->customerId, $found->paymentMethodId, $found->depositAccountId, $found->departmentId, $found->deliveryCountry]);
        $this->assertSame(['3', null, '4'], [$found->taxCodeOf('40'), $found->taxCodeOf('41'), $found->shippingTaxCodeId]);
    }

    #[Test]
    public function an_existing_receipt_gives_its_total_and_vat(): void
    {
        $receipt = RefundReceipt::create(['TotalAmt' => '25.95', 'TxnTaxDetail' => ['TotalTax' => '4.33']]);

        $found = $this->client("SELECT * FROM RefundReceipt WHERE DocNumber IN ('770001')", [$receipt])
            ->findReceipt(new ApiKeyToken('access'), '770001', self::deadline());

        $this->assertSame([2595, 433], [$found?->total->pence, $found?->vat->pence]);
    }

    #[Test]
    public function no_match_gives_nothing(): void
    {
        $this->assertNull($this->client(Mockery::any(), [])->findReceipt(new ApiKeyToken('access'), '1', self::deadline()));
    }

    #[Test]
    public function two_documents_with_one_number_are_refused(): void
    {
        $sale = SalesReceipt::create(['CustomerRef' => ['value' => '5']]);
        $this->expectException(UnexpectedApiResultException::class);

        $this->client(Mockery::any(), [$sale, $sale])->findSale(new ApiKeyToken('access'), '1', self::deadline());
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(string $itemId, string $taxCodeId): array
    {
        return ['DetailType' => 'SalesItemLineDetail', 'SalesItemLineDetail' => ['ItemRef' => ['value' => $itemId], 'TaxCodeRef' => ['value' => $taxCodeId]]];
    }

    /**
     * @param list<object> $rows
     */
    private function client(mixed $query, array $rows): QuickBooksRefundReceiptClient
    {
        $transport = Mockery::mock(QuickBooksTransport::class);
        $transport->shouldReceive('query')->once()->with(Mockery::any(), $query, Mockery::any())->andReturn($rows);

        return new QuickBooksRefundReceiptClient($transport, new NullLogger());
    }

    private static function deadline(): Deadline
    {
        return Deadline::after(new DateTimeImmutable(), 60);
    }
}
