<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\WebhookClientInterface;
use App\Application\Shopwired\DTOs\WebhookDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Responses\WebhookResponse;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

/**
 * @see https://shopwired.readme.io/docs/webhooks
 */
final readonly class WebhookClient implements WebhookClientInterface
{
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT_WEBHOOKS = 'webhooks';

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * @return list<WebhookDTO>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function listWebhooks(): array
    {
        $response = $this->transport->get(self::ENDPOINT_WEBHOOKS);

        /** @var list<WebhookDTO> */
        return self::parseArrayToDomain($response->json(), WebhookResponse::class);
    }
}
