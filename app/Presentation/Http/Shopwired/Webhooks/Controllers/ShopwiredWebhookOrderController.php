<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\Webhooks\Controllers;

use App\Application\Shopwired\Services\HandleOrderWebhookService;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Shopwired\Webhooks\DTOs\WebhookEnvelopeDTO;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ShopwiredWebhookOrderController
{
    public function __construct(private HandleOrderWebhookService $service) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws InvalidEnumValueException
     * @throws RecordNotFoundException When order row not found in database
     * @throws ResourceNotFoundException
     */
    public function __invoke(Request $request): JsonResponse
    {
        $this->service->execute(WebhookEnvelopeDTO::from($request->all())->toRawPayload());

        return new JsonResponse(status: 200);
    }
}
