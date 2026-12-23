<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\ShopwiredPassthroughClientInterface;
use App\Application\Shopwired\DTOs\ShopwiredPassthroughRequestDTO;
use App\Application\Shopwired\DTOs\ShopwiredPassthroughResponseDTO;
use App\Application\Shopwired\Enums\ShopwiredPassthroughFailure;
use App\Application\Shopwired\Results\ShopwiredPassthroughFailureResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Throwable;

final readonly class ShopwiredPassthroughClient implements ShopwiredPassthroughClientInterface
{
    private const int TIMEOUT_BELOW_OCTANE_LIMIT_SECONDS = 25;

    private const int TOO_MANY_REQUESTS = 429;

    private const int SERVICE_UNAVAILABLE = 503;

    private const array RELAYED_HEADERS = ['content-type', 'retry-after', 'x-rate-limit-*'];

    public function __construct(
        private ShopwiredConfig $config,
        private ShopwiredRateLimiter $limiter,
    ) {}

    public function forward(ShopwiredPassthroughRequestDTO $request): ShopwiredPassthroughResponseDTO|ShopwiredPassthroughFailureResult
    {
        try {
            $nextWindowMs = $this->limiter->tryAcquire(ShopwiredTraffic::Web);
        } catch (ExternalServiceUnavailableException) {
            return new ShopwiredPassthroughFailureResult(ShopwiredPassthroughFailure::NotSent);
        }

        if ($nextWindowMs !== null) {
            return new ShopwiredPassthroughFailureResult(ShopwiredPassthroughFailure::NoSlot, (int) \ceil($nextWindowMs / 1000));
        }

        try {
            $response = $this->send($request);
        } catch (Throwable) {
            return new ShopwiredPassthroughFailureResult(ShopwiredPassthroughFailure::OutcomeUnknown);
        }

        // intentional: the caller retries a 503, and ShopWired may have carried out part of this write.
        if ($response->status() === self::SERVICE_UNAVAILABLE && $request->method !== 'GET') {
            return new ShopwiredPassthroughFailureResult(ShopwiredPassthroughFailure::OutcomeUnknown);
        }

        return new ShopwiredPassthroughResponseDTO($response->status(), $response->body(), self::relayedHeaders($response));
    }

    /**
     * @throws Exception
     */
    private function send(ShopwiredPassthroughRequestDTO $request): Response
    {
        $url = \mb_rtrim($this->config->baseUrl, '/') . '/' . $request->path . ($request->query === '' ? '' : '?' . $request->query);

        $pending = Http::withBasicAuth($this->config->apiKey, $this->config->apiSecret)
            ->timeout(self::TIMEOUT_BELOW_OCTANE_LIMIT_SECONDS)
            ->withoutRedirecting()
            ->withBody($request->body, $request->contentType ?? '');

        if ($request->contentType === null) {
            $pending->withRequestMiddleware(static fn(RequestInterface $psrRequest): RequestInterface => $psrRequest->withoutHeader('Content-Type'));
        }

        return $pending->send($request->method, $url);
    }

    /**
     * @return array<string, string>
     */
    private static function relayedHeaders(Response $response): array
    {
        $relayed = [];

        foreach (\array_keys($response->headers()) as $name) {
            $name = (string) $name;

            if (Str::is(self::RELAYED_HEADERS, \mb_strtolower($name))) {
                $relayed[$name] = $response->header($name);
            }
        }

        if ($response->status() === self::TOO_MANY_REQUESTS && $response->header('Retry-After') === '') {
            $relayed['Retry-After'] = (string) ShopwiredRateLimiter::WINDOW_SECONDS;
        }

        return $relayed;
    }
}
