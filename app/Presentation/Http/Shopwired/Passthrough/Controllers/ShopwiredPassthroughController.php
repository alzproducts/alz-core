<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\Passthrough\Controllers;

use App\Application\Contracts\Shopwired\ShopwiredPassthroughClientInterface;
use App\Application\Shopwired\DTOs\ShopwiredPassthroughResponseDTO;
use App\Application\Shopwired\Enums\ShopwiredPassthroughFailure;
use App\Application\Shopwired\Results\ShopwiredPassthroughFailureResult;
use App\Presentation\Http\Api\Responses\ApiErrorResponseDTO;
use App\Presentation\Http\Api\Responses\ApiErrorTypeEnum;
use App\Presentation\Http\Shopwired\Passthrough\ShopwiredPassthroughRequestFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Every failure is returned, never thrown: an error report attaches the request body, and ShopWired bodies hold customer details.
 */
final readonly class ShopwiredPassthroughController
{
    public function __construct(
        private ShopwiredPassthroughClientInterface $client,
    ) {}

    /**
     * @throws BadRequestHttpException
     */
    public function __invoke(Request $request): Response
    {
        $forwarded = ShopwiredPassthroughRequestFactory::fromRequest($request);
        $startedAt = \microtime(true);

        $result = $this->client->forward($forwarded);
        $response = $result instanceof ShopwiredPassthroughResponseDTO
            ? new Response($result->body, $result->status, $result->headers)
            : self::failureResponse($result);

        Log::info('ShopWired passthrough request', [
            'method' => $forwarded->method,
            'path' => $forwarded->path,
            'status' => $response->getStatusCode(),
            'duration_ms' => (int) \round((\microtime(true) - $startedAt) * 1000.0),
        ]);

        return $response;
    }

    private static function failureResponse(ShopwiredPassthroughFailureResult $result): Response
    {
        [$type, $message, $status] = match ($result->failure) {
            ShopwiredPassthroughFailure::NoSlot => [ApiErrorTypeEnum::Error, 'The ShopWired request limit is reached. Please try again shortly.', Response::HTTP_TOO_MANY_REQUESTS],
            ShopwiredPassthroughFailure::NotSent => [ApiErrorTypeEnum::ServiceUnavailable, 'The request was not sent to ShopWired. Please try again shortly.', Response::HTTP_SERVICE_UNAVAILABLE],
            ShopwiredPassthroughFailure::OutcomeUnknown => [ApiErrorTypeEnum::UpstreamError, 'ShopWired did not answer. The request may have been carried out.', Response::HTTP_GATEWAY_TIMEOUT],
        };

        $response = new ApiErrorResponseDTO($type, $message, $status)->toJsonResponse();

        if ($result->retryAfterSeconds !== null) {
            $response->headers->set('Retry-After', (string) $result->retryAfterSeconds);
        }

        return $response;
    }
}
