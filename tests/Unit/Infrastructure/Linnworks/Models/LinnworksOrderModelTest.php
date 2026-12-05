<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Linnworks\Models;

use App\Domain\Linnworks\ValueObjects\LinnworksOrder;
use App\Domain\Linnworks\ValueObjects\LinnworksOrderNote;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Linnworks\Models\LinnworksOrderModel;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinnworksOrderModel::class)]
final class LinnworksOrderModelTest extends TestCase
{
    #[Test]
    public function notes_are_stored_as_snake_case_payloads_with_iso8601_dates(): void
    {
        $attributes = LinnworksOrderModel::attributesFromDomain(self::order([
            new LinnworksOrderNote(
                orderNoteId: new Guid('11111111-2222-3333-4444-555555555555'),
                noteDate: new DateTimeImmutable('2026-03-23T10:30:45+00:00'),
                internal: true,
                note: 'Restocking note',
                createdBy: 'system@example.com',
                noteTypeId: 7,
            ),
            new LinnworksOrderNote(
                orderNoteId: new Guid('66666666-7777-8888-9999-000000000000'),
                noteDate: new DateTimeImmutable('2026-03-24T00:00:00+00:00'),
                internal: false,
                note: 'Customer note',
                createdBy: 'agent',
                noteTypeId: null,
            ),
        ]));

        self::assertSame([
            [
                'order_note_id' => '11111111-2222-3333-4444-555555555555',
                'note_date' => '2026-03-23T10:30:45+00:00',
                'internal' => true,
                'note' => 'Restocking note',
                'created_by' => 'system@example.com',
                'note_type_id' => 7,
            ],
            [
                'order_note_id' => '66666666-7777-8888-9999-000000000000',
                'note_date' => '2026-03-24T00:00:00+00:00',
                'internal' => false,
                'note' => 'Customer note',
                'created_by' => 'agent',
                'note_type_id' => null,
            ],
        ], $attributes['notes']);
    }

    /**
     * @param list<LinnworksOrderNote> $notes
     */
    private static function order(array $notes): LinnworksOrder
    {
        return new LinnworksOrder(
            orderId: Guid::fromTrusted('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'),
            numOrderId: IntId::fromTrusted(1001),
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
            paymentMethodId: Guid::fromTrusted('00000000-0000-0000-0000-000000000099'),
            currency: 'GBP',
            postalServiceName: 'Royal Mail',
            vendor: 'Royal Mail',
            trackingNumber: '',
            postageCost: 3.99,
            postageCostExTax: 3.33,
            channelBuyerName: 'Test Buyer',
            shipEmail: 'test@example.com',
            shipFullName: 'Test Buyer',
            shipCompany: '',
            shipAddress1: '123 Test St',
            shipAddress2: '',
            shipAddress3: '',
            shipTown: 'London',
            shipPostcode: 'SW1A 1AA',
            shipCountry: 'United Kingdom',
            billFullName: 'Test Buyer',
            billCompany: '',
            billAddress1: '123 Test St',
            billAddress2: '',
            billAddress3: '',
            billTown: 'London',
            billPostcode: 'SW1A 1AA',
            billCountry: 'United Kingdom',
            notes: $notes,
        );
    }
}
