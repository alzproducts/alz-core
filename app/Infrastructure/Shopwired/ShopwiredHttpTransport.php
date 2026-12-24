<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Support\ApiRetryStrategy;
use ArrayObject;
use Closure;
use Exception;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LogicException;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Throwable;

final readonly class ShopwiredHttpTransport implements ShopwiredTransportInterface
{
    private const string SERVICE_NAME = 'Shopwired';

    private const int MAX_BACKOFF_MS = 16000;

    public function __construct(
        private ShopwiredConfig $config,
        private ShopwiredErrorHandler $errorHandler,
        private ShopwiredRateLimiter $limiter,
        private ShopwiredTraffic $traffic,
    ) {}

    /**
     * @param array<string, mixed> $query
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function get(
        string $endpoint,
        array $query = [],
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response {
        try {
            return $this->createBaseRequest($retry, $strategy)
                ->send('GET', $endpoint, ['query' => $query])
                ->throw();
        } catch (RequestException $e) {
            throw $this->errorHandler->handleRequestException($e, $endpoint, $query);
        } catch (ConnectionException $e) {
            throw $this->errorHandler->handleConnectionException($e);
        } catch (ExternalServiceUnavailableException $e) {
            throw $e;
        } catch (Exception $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }
    }

    /**
     * @param array<mixed> $data
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function post(
        string $endpoint,
        array $data = [],
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response {
        try {
            return $this->createBaseRequest($retry, $strategy)
                ->send('POST', $endpoint, ['json' => $data])
                ->throw();
        } catch (RequestException $e) {
            throw $this->errorHandler->handleRequestException($e, $endpoint, $data);
        } catch (ConnectionException $e) {
            throw $this->errorHandler->handleConnectionException($e);
        } catch (ExternalServiceUnavailableException $e) {
            throw $e;
        } catch (Exception $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function put(
        string $endpoint,
        array $data = [],
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response {
        try {
            return $this->createBaseRequest($retry, $strategy)
                ->send('PUT', $endpoint, ['json' => $data])
                ->throw();
        } catch (RequestException $e) {
            throw $this->errorHandler->handleRequestException($e, $endpoint, $data);
        } catch (ConnectionException $e) {
            throw $this->errorHandler->handleConnectionException($e);
        } catch (ExternalServiceUnavailableException $e) {
            throw $e;
        } catch (Exception $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function delete(
        string $endpoint,
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response {
        try {
            return $this->createBaseRequest($retry, $strategy)
                ->send('DELETE', $endpoint)
                ->throw();
        } catch (RequestException $e) {
            throw $this->errorHandler->handleRequestException($e, $endpoint, []);
        } catch (ConnectionException $e) {
            throw $this->errorHandler->handleConnectionException($e);
        } catch (ExternalServiceUnavailableException $e) {
            throw $e;
        } catch (Exception $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }
    }

    /**
     * @param array<string, mixed> $query
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function getResource(
        string $resourceType,
        int|string $id,
        string $endpoint,
        array $query = [],
    ): Response {
        try {
            return $this->get("{$endpoint}/{$id}", $query);
        } catch (ResourceNotAvailableException $e) {
            throw new ResourceNotAvailableException(self::SERVICE_NAME, $resourceType, $id, retryAfter: 30, previous: $e);
        }
    }

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     *
     * @throws ExternalServiceUnavailableException
     */
    public function poolPost(array $requests): PoolPostResult
    {
        if ($requests === []) {
            return new PoolPostResult([]);
        }

        try {
            /** @var ArrayObject<string, true> $uncertain */
            $uncertain = new ArrayObject();
            $poolResults = $this->sendPools($requests, $uncertain);
        } catch (RuntimeException $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }

        /** @var array<string, Response> $responses */
        $responses = [];
        /** @var array<string, AbstractApiException> $failures */
        $failures = [];

        foreach ($poolResults as $key => $result) {
            try {
                $responses[$key] = $this->handlePoolResult($key, $result, $requests);
            } catch (AbstractApiException $e) {
                $failures[$key] = $e;
            }
        }

        return new PoolPostResult($responses, \array_values($failures), \array_keys(\array_diff_key($failures, $uncertain->getArrayCopy())));
    }

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     * @param ArrayObject<string, true> $uncertain
     *
     * @return array<string, Response|Throwable>
     *
     * @throws RuntimeException
     */
    private function sendPools(array $requests, ArrayObject $uncertain): array
    {
        $results = [];

        // intentional: one window's slots per pool, as a request waiting for a slot stalls the others in its pool.
        foreach (\array_chunk($requests, ShopwiredRateLimiter::BACKGROUND_REQUESTS_PER_WINDOW, preserve_keys: true) as $chunk) {
            /** @var array<string, Response|Throwable> $chunkResults */
            $chunkResults = Http::pool(fn(Pool $pool): array => $this->buildPoolRequests($pool, $chunk, $uncertain));
            $results += $chunkResults;
        }

        return $results;
    }

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    private function handlePoolResult(string $key, Response|Throwable $result, array $requests): Response
    {
        if ($result instanceof Throwable) {
            Log::error(self::SERVICE_NAME . ' API pool request failed', [
                'key' => $key,
                'error' => $result->getMessage(),
                'exception_class' => $result::class,
            ]);

            if ($result instanceof ConnectionException) {
                throw $this->errorHandler->handleConnectionException($result);
            }

            if ($result instanceof RequestException) {
                throw $this->errorHandler->handleRequestException($result, $requests[$key]['endpoint'] ?? 'unknown', $requests[$key]['data'] ?? []);
            }

            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, $result instanceof ExternalServiceUnavailableException ? $result->retryAfter : null, $result);
        }

        if ($result->failed()) {
            if (!\array_key_exists($key, $requests)) {
                throw new LogicException('Pool result key must exist in original requests');
            }

            try {
                $result->throw();
            } catch (RequestException $e) {
                throw $this->errorHandler->handleRequestException($e, $requests[$key]['endpoint'], $requests[$key]['data']);
            }
        }

        return $result;
    }

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     * @param ArrayObject<string, true> $uncertain
     *
     * @return array<string, PromiseInterface|Response>
     */
    private function buildPoolRequests(Pool $pool, array $requests, ArrayObject $uncertain): array
    {
        $poolRequests = [];

        foreach ($requests as $key => $request) {
            $poolRequests[$key] = $pool
                ->as($key)
                ->baseUrl($this->config->baseUrl)
                ->withBasicAuth($this->config->apiKey, $this->config->apiSecret)
                ->timeout($this->config->timeout)
                ->withRequestMiddleware($this->takeSlot(...))
                ->retry(
                    times: RetryStrategy::Background->times(),
                    sleepMilliseconds: $this->buildSleepClosure(RetryStrategy::Background),
                    when: self::retryNotingUncertainty($key, $uncertain),
                )
                ->post($request['endpoint'], $request['data']);
        }

        return $poolRequests;
    }

    /**
     * Notes a request once any of its attempts may have reached ShopWired and been applied without a usable answer.
     *
     * @param ArrayObject<string, true> $uncertain
     */
    private static function retryNotingUncertainty(string $key, ArrayObject $uncertain): Closure
    {
        $retry = ApiRetryStrategy::defaultRetry();

        return static function (Throwable $failure) use ($key, $uncertain, $retry): bool {
            if (! self::certainlyNotApplied($failure)) {
                $uncertain[$key] = true;
            }

            return $retry($failure);
        };
    }

    private static function certainlyNotApplied(Throwable $failure): bool
    {
        $neverSent = $failure instanceof ExternalServiceUnavailableException;

        return $neverSent || ($failure instanceof RequestException && $failure->response->clientError());
    }

    /**
     * @throws RuntimeException
     */
    private function createBaseRequest(bool $retry, RetryStrategy $strategy): PendingRequest
    {
        $request = Http::baseUrl($this->config->baseUrl)
            ->withBasicAuth(
                $this->config->apiKey,
                $this->config->apiSecret,
            )
            ->timeout($this->config->timeout)
            ->withRequestMiddleware($this->takeSlot(...));

        if ($retry) {
            $request = $request->retry(
                times: $strategy->times(),
                sleepMilliseconds: $this->buildSleepClosure($strategy),
                when: ApiRetryStrategy::defaultRetry(),
            );
        }

        return $request;
    }

    /**
     * Runs on every attempt, retries included.
     *
     * @throws ExternalServiceUnavailableException
     */
    private function takeSlot(RequestInterface $request): RequestInterface
    {
        $this->limiter->acquire($this->traffic);

        return $request;
    }

    /**
     * @return Closure(int, mixed): int
     */
    private function buildSleepClosure(RetryStrategy $strategy): Closure
    {
        $baseMs = $strategy->baseDelayMs();

        if (! $strategy->useExponentialBackoff()) {
            return static fn(int $attempt, mixed $e): int => $baseMs;
        }

        return static fn(int $attempt, mixed $e): int => (int) \min($baseMs * (2 ** ($attempt - 1)), self::MAX_BACKOFF_MS);
    }
}
