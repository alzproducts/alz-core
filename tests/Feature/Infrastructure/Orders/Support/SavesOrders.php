<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Orders\Support;

use App\Application\Contracts\Linnworks\LinnworksOrderRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Domain\Linnworks\ValueObjects\LinnworksOrder;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

trait SavesOrders
{
    private const int SHOPWIRED_ORDER_ID = 2_147_417_001;

    private const string LINNWORKS_ORDER_ID = 'c0417000-0000-4000-8000-000000000001';

    /**
     * @param array<string, string> $contact address fields that replace the fixture's, on both addresses
     */
    private function saveShopwiredOrder(array $contact = [], bool $anonymized = false): void
    {
        $address = [...ShopwiredOrderPayload::address(), ...$contact];
        $order = new ShopwiredOrderWebhookParser()->parseOrder(['object' => [
            ...ShopwiredOrderPayload::order(self::SHOPWIRED_ORDER_ID, 'Credit'),
            'anonymized' => $anonymized,
            'billing_address' => $address,
            'shipping_address' => $address,
        ]]);
        self::assertNotNull($order);

        $this->app->make(OrderRepositoryInterface::class)->saveFromWebhook($order);
    }

    private function saveLinnworksOrder(string $billEmail): void
    {
        $this->app->make(LinnworksOrderRepositoryInterface::class)->save(new LinnworksOrder(
            orderId: new Guid(self::LINNWORKS_ORDER_ID),
            numOrderId: IntId::from(2_147_417_001),
            processed: true,
            lastUpdated: new DateTimeImmutable('2026-03-23T10:00:00+00:00'),
            referenceNum: 'REF-1',
            externalReferenceNum: '',
            status: 1,
            isCancelled: false,
            fulfilmentLocationId: '00000000-0000-0000-0000-000000000000',
            source: 'SHOPWIRED',
            subSource: 'web',
            totalCharge: 29.99,
            subtotal: 24.99,
            tax: 5.00,
            paymentMethod: 'PayPal',
            paymentMethodId: new Guid('00000000-0000-0000-0000-000000000099'),
            currency: 'GBP',
            postalServiceName: 'Royal Mail',
            vendor: 'Royal Mail',
            trackingNumber: '',
            postageCost: 3.99,
            postageCostExTax: 3.33,
            channelBuyerName: 'Test Buyer',
            shipEmail: '',
            shipFullName: '',
            shipCompany: '',
            shipAddress1: '1 Test Street',
            shipAddress2: '',
            shipAddress3: '',
            shipTown: 'Testtown',
            shipPostcode: '',
            shipCountry: 'United Kingdom',
            billFullName: '',
            billCompany: '',
            billAddress1: '1 Test Street',
            billAddress2: '',
            billAddress3: '',
            billTown: 'Testtown',
            billPostcode: '',
            billCountry: 'United Kingdom',
            billEmail: $billEmail,
        ));
    }

    private function shopwiredKey(): ?string
    {
        return DB::table('shopwired.orders')->where('external_id', self::SHOPWIRED_ORDER_ID)->sole(['customer_key'])->customer_key;
    }

    private function linnworksKey(): ?string
    {
        return DB::table('linnworks.orders')->where('linnworks_order_id', self::LINNWORKS_ORDER_ID)->sole(['customer_key'])->customer_key;
    }
}
