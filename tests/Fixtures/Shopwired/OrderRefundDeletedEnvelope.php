<?php

declare(strict_types=1);

namespace Tests\Fixtures\Shopwired;

/**
 * A ShopWired `order.refund.deleted` webhook envelope, as POSTed to the order webhook route.
 *
 * NOT captured from a real delivery: production stores only the envelope metadata
 * (`shopwired.webhook_events` has no payload column), so no real body was available.
 * Built from the documented ShopWired webhook shape instead:
 * - envelope `{timestamp, event: {id, topic, subjectId, data}}`, as `WebhookEnvelopeDTO` reads it;
 * - for refund topics `subjectId` is the refund ID, not the order ID;
 * - `data.object` is the refund resource, carrying its parent `orderId`, the same body the
 *   `order.refund.created` topic sends (see `ShopwiredOrderWebhookParserTest::validRefundPayload`).
 */
final class OrderRefundDeletedEnvelope
{
    public const int WEBHOOK_ID = 50211;

    public const int REFUND_ID = 128409325;

    public const int ORDER_ID = 11479559;

    /**
     * @return array{timestamp: string, event: array{id: int, topic: string, subjectId: int, data: array<string, mixed>}}
     */
    public static function envelope(): array
    {
        return [
            'timestamp' => 'Tue, 17 Mar 2026 09:12:44 +0000',
            'event' => [
                'id' => self::WEBHOOK_ID,
                'topic' => 'order.refund.deleted',
                'subjectId' => self::REFUND_ID,
                'data' => [
                    'object' => [
                        'id' => self::REFUND_ID,
                        'orderId' => self::ORDER_ID,
                        'createdAt' => 'Mon, 16 Mar 2026 10:35:33 +0000',
                        'amount' => 14.95,
                        'description' => 'Date:16-03-2026>14.95*DOR-SSD1*Not big enough>',
                    ],
                ],
            ],
        ];
    }
}
