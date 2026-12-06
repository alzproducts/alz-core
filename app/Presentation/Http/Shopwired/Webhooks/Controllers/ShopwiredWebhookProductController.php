<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\Webhooks\Controllers;

use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\Services\HandleProductWebhookService;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Shopwired\Webhooks\DTOs\WebhookEnvelopeDTO;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ShopwiredWebhookProductController
{
    public function __construct(private HandleProductWebhookService $service) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws InvalidEnumValueException
     * @throws InvalidSkuException
     * @throws RecordNotFoundException When product row not found in database
     * @throws ResourceNotFoundException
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
