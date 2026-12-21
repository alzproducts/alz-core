<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Seeds ShopWired orders, Linnworks orders, relations and return rows for the related-orders classification.
 *
 * The using class declares `private int $nextNumOrderId` at a range no other test seeds; it also numbers return rows.
 */
trait SeedsRelatedLinnworksOrders
{
    protected const string SPLIT = 'SPLIT';

    protected const string MERGE = 'ORDER MERGE';

    protected const string RESEND = 'Order item resend';

    protected const string EXCHANGE = 'Order item exchange';

    /** Decision-table rows (T1–T12) and the class each gives its fixture's target order. */
    protected const array DECISION_TABLE = [
        'T1' => 'merge_source',
        'T2' => 'unclassified',
        'T3' => 'resend',
        'T4' => 'exchange',
        'T5' => 'unclassified',
        'T6' => 'resend',
        'T7' => 'exchange',
        'T8' => 'unclassified',
        'T9' => 'resend',
        'T10' => 'split',
        'T11' => 'direct',
        'T12' => 'merged',
    ];

    private function shopwiredOrder(
        int $externalId,
        int $reference,
        string $lifecycleStatus = 'processing',
        string $placedAt = '2026-11-01 10:00:00+00',
    ): void {
        DB::table('shopwired.orders')->insert([
            'id' => (string) Str::uuid(),
            'external_id' => $externalId,
            'reference' => $reference,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => $lifecycleStatus,
            'customer_id' => 1,
            'customer_type' => 1,
            'billing_name' => 'Test Buyer',
            'billing_email' => 'buyer@example.test',
            'billing_address_line1' => '1 Test Street',
            'billing_city' => 'Testville',
            'billing_postcode' => 'TE1 1ST',
            'billing_country' => 'United Kingdom',
            'delivery_name' => 'Test Buyer',
            'delivery_email' => 'buyer@example.test',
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
    }

    private function linnworksOrder(
        ?string $secondaryReference,
        string $referenceNum,
        ?int $numOrderId = null,
        string $receivedDate = '2026-11-01 10:00:00+00',
    ): string {
        $linnworksOrderId = (string) Str::uuid();

        DB::table('linnworks.orders')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'num_order_id' => $numOrderId ?? $this->nextNumOrderId++,
            'processed' => false,
            'last_updated' => $receivedDate,
            'received_date' => $receivedDate,
            'reference_num' => $referenceNum,
            'external_reference_num' => '',
            'secondary_reference' => $secondaryReference,
            'status' => 1,
            'is_cancelled' => false,
            'source' => 'SHOPWIRED',
            'sub_source' => '',
            'fulfilment_location_id' => (string) Str::uuid(),
            'folder_names' => '[]',
            'total_charge' => '10.00',
            'subtotal' => '10.00',
            'tax' => '0.00',
            'payment_method' => 'card',
            'payment_method_id' => (string) Str::uuid(),
            'currency' => 'GBP',
            'postal_service_name' => '',
            'vendor' => '',
            'postage_cost' => '0.00',
            'postage_cost_ex_tax' => '0.00',
            'tracking_number' => '',
            'channel_buyer_name' => '',
            'ship_email' => '',
            'ship_full_name' => '',
            'ship_company' => '',
            'ship_address1' => '',
            'ship_address2' => '',
            'ship_address3' => '',
            'ship_town' => '',
            'ship_postcode' => '',
            'ship_country' => '',
            'bill_full_name' => '',
            'bill_company' => '',
            'bill_address1' => '',
            'bill_address2' => '',
            'bill_address3' => '',
            'bill_town' => '',
            'bill_postcode' => '',
            'bill_country' => '',
            'created_at' => $receivedDate,
            'updated_at' => $receivedDate,
        ]);

        return $linnworksOrderId;
    }

    /** A line of the SKU on the ShopWired order. */
    private function shopwiredLine(int $externalId, string $sku, int $quantity = 1): string
    {
        $lineId = (string) Str::uuid();
        DB::table('shopwired.order_products')->insert([
            'id' => $lineId,
            'order_id' => DB::table('shopwired.orders')->where('external_id', $externalId)->value('id'),
            'order_external_id' => $externalId,
            'external_id' => 1,
            'title' => 'Line ' . $sku,
            'sku' => $sku,
            'price' => '10.000000', 'price_vat' => '0.000000', 'total' => '10.000000', 'total_vat' => '0.000000',
            'original_price' => '10.000000',
            'cost_price' => null,
            'quantity' => $quantity,
            'vat_rate' => '20.0',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $lineId;
    }

    /**
     * A despatched Linnworks order line of the SKU at the despatch unit cost.
     *
     * @return string its row id
     */
    private function linnworksItem(
        string $linnworksOrderId,
        string $sku,
        string $cost,
        int $quantity = 1,
        ?string $stockItemId = null,
        ?string $parentRowId = null,
    ): string {
        $rowId = (string) Str::uuid();
        DB::table('linnworks.order_items')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'row_id' => $rowId,
            'parent_item_id' => $parentRowId,
            'stock_item_id' => $stockItemId ?? (string) Str::uuid(),
            'item_number' => 'N',
            'sku' => $sku,
            'item_source' => 'x',
            'title' => 't',
            'category_id' => (string) Str::uuid(),
            'quantity' => $quantity,
            'price_per_unit' => '1.0000',
            'unit_cost' => '0.0000',
            'despatch_stock_unit_cost' => $cost,
            'discount' => '0', 'tax_rate' => '0', 'cost' => '0', 'cost_inc_tax' => '0', 'sales_tax' => '0',
            'tax_cost_inclusive' => false,
            'discount_value' => '0', 'weight' => '0',
            'channel_sku' => '', 'channel_title' => '',
            'batch_number_scan_required' => false, 'serial_number_scan_required' => false,
            'is_service' => false, 'is_unlinked' => false,
            'added_date' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00', 'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $rowId;
    }

    /**
     * A linnworks.order_refunds row of the amount (VAT inclusive) on the Linnworks line, or on none.
     *
     * @return string its pk_refund_row_id
     */
    private function itemRefund(
        string $linnworksOrderId,
        ?string $rowId,
        string $amount,
        bool $actioned = true,
        string $createDate = '2026-11-01 12:00:00+00',
    ): string {
        $refundRowId = (string) Str::uuid();
        DB::table('linnworks.order_refunds')->insert([
            'id' => (string) Str::uuid(),
            'pk_refund_row_id' => $refundRowId,
            'fk_order_id' => $linnworksOrderId,
            'amount' => $amount,
            'fk_bank_id' => (string) Str::uuid(),
            'fk_order_item_id' => $rowId,
            'actioned' => $actioned,
            'accounting_exported' => false,
            'create_date' => $createDate,
            'action_date' => $actioned ? $createDate : null,
            'retry_count' => 0,
            'is_channel_initiated' => false,
            'refunded_unit' => 0,
            'created_at' => $createDate,
            'updated_at' => $createDate,
        ]);

        return $refundRowId;
    }

    /** An actioned linnworks.order_returns row of the units on the Linnworks line, linked to the refund if given. */
    private function itemReturn(
        string $linnworksOrderId,
        string $rowId,
        string $rowType,
        int $quantity = 1,
        ?string $refundRowId = null,
    ): void {
        DB::table('linnworks.order_returns')->insert([
            'id' => (string) Str::uuid(),
            'pk_return_id' => $this->nextNumOrderId++,
            'row_type' => $rowType,
            'return_reference' => '',
            'fk_order_id' => $linnworksOrderId,
            'fk_order_item_row_id' => $rowId,
            'reason' => '',
            'category' => '',
            'return_qty' => $quantity,
            'scrapped' => false,
            'last_date' => '2026-11-02 10:00:00+00',
            'fk_refund_row_id' => $refundRowId,
            'return_date' => '2026-11-02 10:00:00+00',
            'b_logical_delete' => false,
            'rma_header_id' => 0,
            'status_header' => 0,
            'actioned' => true,
            'actioned_date' => '2026-11-02 10:00:00+00',
            'created_at' => '2026-11-02 10:00:00+00',
            'updated_at' => '2026-11-02 10:00:00+00',
        ]);
    }

    private function relation(string $linkType, string $parent, string $child): void
    {
        DB::table('linnworks.order_relations')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_relation_id' => (string) Str::uuid(),
            'parent_linnworks_order_id' => $parent,
            'child_linnworks_order_id' => $child,
            'link_type' => $linkType,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }

    /** A linnworks.order_returns row from $order naming $newOrder as fk_new_order_id. */
    private function returnRow(string $rowType, string $order, string $newOrder, bool $deleted = false): void
    {
        DB::table('linnworks.order_returns')->insert([
            'id' => (string) Str::uuid(),
            'pk_return_id' => $this->nextNumOrderId++,
            'row_type' => $rowType,
            'return_reference' => '',
            'fk_order_id' => $order,
            'reason' => '',
            'category' => '',
            'return_qty' => 1,
            'scrapped' => false,
            'last_date' => '2026-11-01 10:00:00+00',
            'fk_new_order_id' => $newOrder,
            'return_date' => '2026-11-01 10:00:00+00',
            'b_logical_delete' => $deleted,
            'rma_header_id' => 0,
            'status_header' => 0,
            'actioned' => true,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }

    /**
     * Seeds one decision-table row's fixture under a new ShopWired order: its original Linnworks order carries the
     * ShopWired external id, and every other order it creates is dated $relatedDate.
     *
     * @return array{string, string} the original Linnworks order and the fixture's target order
     */
    private function decisionTableFixture(
        string $row,
        int $externalId,
        int $reference,
        string $placedAt = '2026-11-01 10:00:00+00',
        string $relatedDate = '2026-11-01 10:00:00+00',
    ): array {
        $this->shopwiredOrder($externalId, $reference, placedAt: $placedAt);
        $original = $this->linnworksOrder((string) $externalId, 'A' . $reference, receivedDate: $placedAt);
        $new = fn(string $referenceNum): string => $this->linnworksOrder(null, $referenceNum, receivedDate: $relatedDate);

        $target = match ($row) {
            'T1' => $this->mergedAway($original, $new),
            'T2' => $this->returned($original, $new('NEW'), ['2', '1'], []),
            'T3' => $this->returned($original, $new('NEW'), ['RESEND'], [self::EXCHANGE]),
            'T4' => $this->returned($original, $new('NEW'), ['1'], [self::RESEND]),
            'T5' => $this->returned($original, $new('NEW'), [], [self::RESEND, self::EXCHANGE]),
            'T6' => $this->returned($original, $new('NEW'), [], [self::RESEND]),
            'T7' => $this->returned($original, $new('NEW'), [], [self::EXCHANGE]),
            'T8' => $this->returned($original, $new('NEW'), [], ['Order item replacement']),
            'T9' => $this->splitOfResend($original, $new),
            'T10' => $this->returned($original, $new('PIECE'), [], [self::SPLIT]),
            'T11' => $original,
            'T12' => $this->mergedInto($original, $new('MERGED')),
            default => throw new InvalidArgumentException("No decision-table row {$row}"),
        };

        return [$original, $target];
    }

    /** @param Closure(string): string $new */
    private function mergedAway(string $original, Closure $new): string
    {
        $this->relation(self::MERGE, $new('MERGED'), $original);
        $this->returnRow('2', $new('OTHER'), $original);

        return $original;
    }

    /**
     * @param list<string> $rowTypes
     * @param list<string> $linkTypes
     */
    private function returned(string $original, string $child, array $rowTypes, array $linkTypes): string
    {
        foreach ($rowTypes as $rowType) {
            $this->returnRow($rowType, $original, $child);
        }
        foreach ($linkTypes as $linkType) {
            $this->relation($linkType, $original, $child);
        }

        return $child;
    }

    /** @param Closure(string): string $new */
    private function splitOfResend(string $original, Closure $new): string
    {
        $resend = $this->returned($original, $new('RESEND'), [], [self::RESEND]);

        return $this->returned($resend, $new('PIECE'), [], [self::SPLIT]);
    }

    private function mergedInto(string $original, string $merged): string
    {
        $this->relation(self::MERGE, $merged, $original);

        return $merged;
    }
}
