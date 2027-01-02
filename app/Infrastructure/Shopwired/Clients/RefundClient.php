<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\OrderRefund\ShopwiredRefundClientInterface;
use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\OrderRefund\Results\RefundSendResult;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\OrderRefund\Enums\RefundSendOutcome;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\OrderRefund\ValueObjects\RefundableOrder;
use App\Domain\OrderRefund\ValueObjects\RefundTag;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use Illuminate\Http\Client\RequestException;
use Override;

/**
 * @see https://shopwired.readme.io/reference/createorderrefund
 */
final readonly class RefundClient implements ShopwiredRefundClientInterface
{
    public function __construct(
        private ShopwiredTransportInterface $transport,
        private OrderClientInterface $orders,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotAvailableException
     */
    #[Override]
    public function readOrder(int $orderExternalId): RefundableOrder
    {
        $order = $this->orders->getOrderById($orderExternalId);
        if ($order->refunds === null) {
            throw new InvalidApiResponseException('Shopwired', 'The order came back without its refunds');
        }

        return new RefundableOrder($order);
    }

    #[Override]
    public function createRefund(int $orderExternalId, PenceAmount $amount, RefundTag $tag): RefundSendResult
    {
        try {
            $response = $this->transport->post(
                "orders/{$orderExternalId}/refunds",
                ['amount' => (float) $amount->toDecimal(), 'comment' => $tag->comment()],
                retry: false,
            );
        } catch (AbstractApiException $e) {
            return self::failure($e);
        }

        $refundId = $response->json('id');

        return new RefundSendResult(
            RefundSendOutcome::fromStatus($response->status()),
            shopwiredRefundId: \is_int($refundId) ? $refundId : null,
        );
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws ResourceNotAvailableException
     */
    #[Override]
    public function setStatus(int $orderExternalId, int $statusId): void
    {
        $this->transport->post("orders/{$orderExternalId}/status", ['status' => $statusId, 'sendEmail' => true], retry: false);
    }

    private static function failure(AbstractApiException $e): RefundSendResult
    {
        if ($e instanceof ExternalServiceUnavailableException && $e->refusedByOwnLimiter) {
            return new RefundSendResult(RefundSendOutcome::NotSent);
        }

        $cause = $e->getPrevious();
        $status = $cause instanceof RequestException ? $cause->response->status() : null;

        return new RefundSendResult(
            RefundSendOutcome::fromStatus($status),
            reason: "ShopWired refused the refund: {$e->getMessage()}",
        );
    }
}
