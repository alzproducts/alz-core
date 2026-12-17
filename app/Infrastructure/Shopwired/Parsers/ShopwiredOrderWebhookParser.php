<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Parsers;

use App\Application\Contracts\Shopwired\OrderWebhookParserInterface;
use App\Application\Shopwired\DTOs\WebhookOrderRefundDeletedDTO;
use App\Application\Shopwired\DTOs\WebhookOrderRefundResultDTO;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Responses\OrderRefundCreatedResponse;
use App\Infrastructure\Shopwired\Responses\OrderResponse;
use App\Infrastructure\Shopwired\Responses\OrderStatusChangedResponse;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

final readonly class ShopwiredOrderWebhookParser implements OrderWebhookParserInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseOrder(array $data): ?Order
    {
        /** @var array<string, mixed> $object */
        $object = $data['object'] ?? [];

        if (!isset($object['reference'])) {
            return null;
        }

        try {
            return OrderResponse::from($object)->toDomain();
        } catch (TypeError|CannotCreateData $e) {
            Log::error('ShopWired order webhook payload type mismatch', ['error' => $e->getMessage()]);
            throw new InvalidApiResponseException('ShopWired', previous: $e);
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseOrderStatus(array $data): OrderStatus
    {
        try {
            /** @var array{newStatus: array<string, mixed>} $data */
            return OrderStatusChangedResponse::from($data['newStatus'])->toDomain();
        } catch (TypeError|CannotCreateData $e) {
            Log::error('ShopWired order status webhook payload type mismatch', ['error' => $e->getMessage()]);
            throw new InvalidApiResponseException('ShopWired', previous: $e);
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseOrderRefund(array $data): WebhookOrderRefundResultDTO
    {
        try {
            if (!\array_key_exists('object', $data)) {
                throw new InvalidApiResponseException('ShopWired', previous: new RuntimeException('Missing "object" key in refund webhook payload'));
            }

            /** @var array{object: array<string, mixed>} $data */
            $response = OrderRefundCreatedResponse::from($data['object']);

            return new WebhookOrderRefundResultDTO(
                orderId: IntId::from($response->orderId),
                refund: $response->toDomain(),
            );
        } catch (TypeError|CannotCreateData $e) {
            Log::error('ShopWired order refund webhook payload type mismatch', ['error' => $e->getMessage()]);
            throw new InvalidApiResponseException('ShopWired', previous: $e);
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseRefundDeleted(array $data): WebhookOrderRefundDeletedDTO
    {
        if (!\array_key_exists('object', $data) || !\is_array($data['object'])) {
            throw new InvalidApiResponseException('ShopWired', previous: new RuntimeException('Missing "object" key in refund delete webhook payload'));
        }

        /** @var array<string, mixed> $object */
        $object = $data['object'];

        return new WebhookOrderRefundDeletedDTO(
            orderId: self::refundDeleteId($object, 'orderId'),
            refundExternalId: self::refundDeleteId($object, 'id'),
        );
    }

    /**
     * @param array<string, mixed> $object
     *
     * @throws InvalidApiResponseException
     */
    private static function refundDeleteId(array $object, string $key): IntId
    {
        if (!\array_key_exists($key, $object) || !\is_int($object[$key])) {
            throw new InvalidApiResponseException('ShopWired', previous: new RuntimeException("Missing or non-integer \"{$key}\" in refund delete webhook payload"));
        }

        try {
            return IntId::from($object[$key]);
        } catch (InvalidArgumentException $e) {
            throw new InvalidApiResponseException('ShopWired', previous: $e);
        }
    }
}
