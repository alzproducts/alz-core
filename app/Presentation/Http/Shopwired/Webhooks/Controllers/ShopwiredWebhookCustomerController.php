<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\Webhooks\Controllers;

use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\Services\HandleCustomerWebhookService;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Presentation\Http\Shopwired\Webhooks\DTOs\WebhookEnvelopeDTO;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ShopwiredWebhookCustomerController
{
    public function __construct(private HandleCustomerWebhookService $service) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws InvalidApiResponseException
     * @throws InvalidEnumValueException
     */
    public function __invoke(Request $request): JsonResponse
    {
        $envelope = WebhookEnvelopeDTO::from($request->all());
        $this->service->execute(new RawWebhookPayloadDTO(
            eventTime: $envelope->timestamp,
            webhookId: $envelope->event->id,
            topic: $envelope->event->topic,
            subjectId: $envelope->event->subjectId,
            data: $envelope->event->data,
        ));

        return new JsonResponse(status: 200);
    }
}
