<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\DocumentRunLabelsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\InvoiceDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SalesReceiptDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\StructuredAddressDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SyncOrderDTO;
use App\Application\QuickBooks\OrderSync\Enums\FailReason;
use App\Application\QuickBooks\OrderSync\Transformers\DocumentDraftTransformer;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use App\Domain\QuickBooks\OrderSync\Enums\PaymentKey;
use Eris\Generator;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

#[CoversNothing]
final class DocumentDraftProperties extends AbstractPropertyTestCase
{
    private const array DOCUMENT_OF_METHOD = [
        'Admin Order' => [DocType::Invoice, null],
        'Offline' => [DocType::Invoice, null],
        'Credit' => [DocType::Invoice, null],
        'PayPal' => [DocType::SalesReceipt, PaymentKey::PayPal],
        'Opayo Hosted' => [DocType::SalesReceipt, PaymentKey::CardOpayo],
        'Opayo Direct' => [DocType::SalesReceipt, PaymentKey::CardOpayo],
        'Opayo Form' => [DocType::SalesReceipt, PaymentKey::CardOpayo],
        'ShopWired Payments' => [DocType::SalesReceipt, PaymentKey::ShopWiredPayments],
        'Sagepay Direct' => [DocType::SalesReceipt, null],
        'Sagepay Form' => [DocType::SalesReceipt, null],
        'Sagepay Hosted' => [DocType::SalesReceipt, null],
        'eBay' => [DocType::SalesReceipt, null],
    ];

    #[Test]
    public function the_payment_method_decides_the_document_type_and_payment_key(): void
    {
        $this->property(
            static function (string $method, array $billing, string $comments, string $transactionId): void {
                $draft = self::draft(GeneratedOrder::of(
                    RawPaymentMethod::from($method),
                    $billing,
                    comments: $comments,
                    transactionId: $transactionId,
                ));

                self::assertSame(
                    self::DOCUMENT_OF_METHOD[$method],
                    [$draft->docType(), $draft instanceof SalesReceiptDraftDTO ? $draft->paymentKey : null],
                );
            },
            self::anyMethod(),
            GeneratedOrder::contact(),
            Generators::string(),
            Generators::string(),
        );
    }

    #[Test]
    public function an_unsupported_vat_rate_fails_the_whole_order(): void
    {
        $rate = Generators::elements(0.0, 20.0, 0.0, 20.0, 0.0, 20.0, 20.5, 19.9, 0.1, 5.0, 17.5, null);

        $this->property(
            static function (string $method, array $goodsRates, int $shippingPence, ?float $shippingRate): void {
                $result = DocumentDraftTransformer::build(SyncOrderFixture::order(
                    lines: \array_map(static fn(?float $goodsRate) => SyncOrderFixture::line(vatRate: $goodsRate), $goodsRates),
                    paymentMethod: RawPaymentMethod::from($method),
                    shippingTotalNet: Pence::toMoney($shippingPence)->toString(),
                    shippingVatRate: $shippingRate,
                ), DocumentRunLabelsDTO::none());

                $charged = $shippingPence === 0 ? $goodsRates : [...$goodsRates, $shippingRate];
                $supported = \array_all($charged, static fn(?float $percent): bool => $percent === 0.0 || $percent === 20.0);

                self::assertSame(
                    $supported ? [true, null] : [false, FailReason::TaxRateUnsupported],
                    [$result->draft !== null, $result->failReason],
                );
            },
            self::anyMethod(),
            Generators::oneOf(Generators::vector(1, $rate), Generators::vector(2, $rate), Generators::vector(3, $rate)),
            Generators::oneOf(Generators::constant(0), WholeNumber::between(1, 10_000)),
            $rate,
        );
    }

    #[Test]
    public function the_document_number_date_and_email_come_from_the_order(): void
    {
        $this->property(
            static function (string $method, int $reference, string $prefix, string $email, int $day, int $minute): void {
                $date = \gmdate('Y-m-d', $day * 86_400);
                // intentional: 01:00 to 22:59 UTC, when London is on the same date all year.
                $time = \gmdate('H:i:s', 3600 + $minute * 60);

                $core = self::draft(GeneratedOrder::of(
                    RawPaymentMethod::from($method),
                    reference: (string) $reference,
                    createdAt: "{$date} {$time}",
                    email: $email,
                ), new DocumentRunLabelsDTO($prefix, ''))->core;

                self::assertSame(
                    ["{$prefix}A{$reference}", $date, $email],
                    [$core->docNumber, $core->txnDate->format('Y-m-d'), $core->billEmail],
                );
            },
            self::anyMethod(),
            WholeNumber::between(1, 10_000_000),
            Generators::string(),
            Generators::string(),
            WholeNumber::between(18_000, 25_000),
            WholeNumber::between(0, 1319),
        );
    }

    #[Test]
    public function the_customer_is_named_as_the_zap_names_them(): void
    {
        $this->property(
            static function (string $method, array $billing, string $suffix, string $phone): void {
                $order = GeneratedOrder::of(RawPaymentMethod::from($method), $billing, phone: $phone);
                [$name, $company, , , , , $postcode] = $billing;
                $names = \explode(' ', $name . ' ');
                $shown = self::withoutFirstColonAndSemicolon($company === '' ? $name : $company);

                $customer = self::draft($order, new DocumentRunLabelsDTO('', $suffix))->core->customer;

                self::assertSame([
                    $shown . (self::DOCUMENT_OF_METHOD[$method][0] === DocType::SalesReceipt ? ", {$postcode}" : '') . $suffix,
                    self::withoutFirstColonAndSemicolon($names[0]),
                    self::withoutFirstColonAndSemicolon($names[1]),
                    $company,
                    $order->billingEmail,
                    $phone,
                    self::structured($billing),
                ], [
                    $customer->displayName,
                    $customer->givenName,
                    $customer->familyName,
                    $customer->companyName,
                    $customer->email,
                    $customer->phone,
                    self::fields($customer->billingAddress),
                ]);
            },
            self::anyMethod(),
            GeneratedOrder::contact(),
            Generators::string(),
            Generators::string(),
        );
    }

    #[Test]
    public function an_invoice_carries_the_zaps_addresses_and_text_fields(): void
    {
        $this->property(
            static function (string $method, array $billing, array $delivery, string $comments, string $shippingMethod): void {
                $invoice = self::draft(GeneratedOrder::of(
                    RawPaymentMethod::from($method),
                    $billing,
                    $delivery,
                    comments: $comments,
                    shippingMethod: $shippingMethod,
                ));

                self::assertInstanceOf(InvoiceDraftDTO::class, $invoice);
                self::assertSame([
                    self::lines($billing[0], $billing[1], $billing),
                    self::lines($delivery[1], $delivery[0], $delivery),
                    self::poNumber($comments),
                    self::shipVia($shippingMethod),
                ], [
                    $invoice->billingAddressText,
                    $invoice->shippingAddressText,
                    $invoice->poNumberCustomField,
                    $invoice->shipVia,
                ]);
            },
            self::methodsFor(DocType::Invoice),
            GeneratedOrder::contact(),
            GeneratedOrder::contact(),
            GeneratedOrder::textOf('REFERENCE', 'Reference', 'reference', ' ', ' PO 12a', "\n", '*>'),
            GeneratedOrder::textOf('Next Day ', 'International Tracked Delivery', ' ', ':', ';', '(', ')'),
        );
    }

    #[Test]
    public function a_sales_receipt_carries_the_zaps_addresses_and_references(): void
    {
        $this->property(
            static function (string $method, int $reference, array $billing, array $delivery, string $transactionId): void {
                $receipt = self::draft(GeneratedOrder::of(
                    RawPaymentMethod::from($method),
                    $billing,
                    $delivery,
                    (string) $reference,
                    transactionId: $transactionId,
                ), new DocumentRunLabelsDTO('RUN-', ''));

                self::assertInstanceOf(SalesReceiptDraftDTO::class, $receipt);
                self::assertSame([
                    "A{$reference}",
                    self::structured($billing),
                    self::structured($delivery),
                    \preg_match('/\{/', $transactionId) === 1 ? '' : $transactionId,
                ], [
                    $receipt->paymentRefNum,
                    self::fields($receipt->billingAddress),
                    self::fields($receipt->shippingAddress),
                    $receipt->transactionIdCustomField,
                ]);
            },
            self::methodsFor(DocType::SalesReceipt),
            WholeNumber::between(1, 10_000_000),
            GeneratedOrder::contact(),
            GeneratedOrder::contact(),
            GeneratedOrder::textOf('{', '}', 'TX-1', '9f', '-'),
        );
    }
    /**
     * @return Generator<mixed>
     */
    private static function anyMethod(): Generator
    {
        return Generators::elements(...\array_column(RawPaymentMethod::cases(), 'value'));
    }

    /**
     * @return Generator<mixed>
     */
    private static function methodsFor(DocType $docType): Generator
    {
        return Generators::elements(...\array_keys(\array_filter(
            self::DOCUMENT_OF_METHOD,
            static fn(array $document): bool => $document[0] === $docType,
        )));
    }

    private static function draft(SyncOrderDTO $order, ?DocumentRunLabelsDTO $labels = null): InvoiceDraftDTO|SalesReceiptDraftDTO
    {
        $draft = DocumentDraftTransformer::build($order, $labels ?? DocumentRunLabelsDTO::none())->draft;
        self::assertNotNull($draft);

        return $draft;
    }

    private static function withoutFirstColonAndSemicolon(string $text): string
    {
        return \implode('', \explode(';', \implode('', \explode(':', $text, 2)), 2));
    }

    private static function poNumber(string $comments): string
    {
        return \str_contains($comments, '*>') || \preg_match('/REFERENCE(.*?)(?:REFERENCE|\z)/s', \mb_strtoupper($comments), $found) !== 1
            ? ''
            : \implode('', \explode(' ', $found[1], 2));
    }

    private static function shipVia(string $shippingMethod): string
    {
        return \mb_substr(\mb_trim(\explode('(', self::withoutFirstColonAndSemicolon($shippingMethod))[0]), 0, 31);
    }

    /**
     * @param array{string, string, string, string, string, string, string, string} $contact
     */
    private static function lines(string $first, string $second, array $contact): string
    {
        [, , $line1, $line2, $line3, $city, $postcode, $country] = $contact;

        return "{$first}\n{$second}\n{$line1}\n{$line2}\n{$line3}\n{$city}, {$postcode}\n{$country}";
    }

    /**
     * @param array{string, string, string, string, string, string, string, string} $contact
     *
     * @return list<string>
     */
    private static function structured(array $contact): array
    {
        [, , $line1, $line2, , $city, $postcode, $country] = $contact;

        return [$line1, $line2, $city, $postcode, $country];
    }

    /**
     * @return list<string>
     */
    private static function fields(StructuredAddressDTO $address): array
    {
        return [$address->line1, $address->line2, $address->city, $address->postcode, $address->country];
    }
}
