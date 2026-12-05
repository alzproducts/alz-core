<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Mixpanel\Contracts\MixpanelTransportInterface;
use App\Infrastructure\Mixpanel\Enums\MixpanelLogLevel;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

final readonly class LoggingMixpanelTransport implements MixpanelTransportInterface
{
    private const string SERVICE_NAME = 'Mixpanel';
    private const int MAX_BODY_LENGTH = 1000;

    public function __construct(
        private MixpanelTransportInterface $inner,
        private MixpanelLogLevel $logLevel,
    ) {}

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function request(
        string $method,
        string $url,
        ?string $body = null,
        ?string $contentType = null,
        bool $retry = true,
    ): Response {
        $endpoint = self::extractEndpoint($url);

        $this->logRequest($method, $endpoint, $body);
        $start = \microtime(true);

        $response = $this->inner->request($method, $url, $body, $contentType, $retry);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    private static function extractEndpoint(string $url): string
    {
        $path = \parse_url($url, PHP_URL_PATH);
        $query = \parse_url($url, PHP_URL_QUERY);

        if (!\is_string($path)) {
            return '/';
        }

        return \is_string($query) ? "{$path}?{$query}" : $path;
    }

    private function logRequest(string $method, string $endpoint, ?string $body): void
    {
        $context = ['method' => $method, 'endpoint' => $endpoint];

        if ($this->logLevel === MixpanelLogLevel::Debug && $body !== null) {
            $context['body'] = self::truncate($body);
        }

        Log::debug(self::SERVICE_NAME . ' API request', $context);
    }

    private function logResponse(string $endpoint, Response $response, float $duration): void
    {
        $context = [
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'duration_ms' => \round($duration * 1000, 2),
        ];

        if ($this->logLevel === MixpanelLogLevel::Debug) {
            $context['body'] = self::truncate($response->body());
        }

        Log::debug(self::SERVICE_NAME . ' API response', $context);
    }

    private static function truncate(string $body): string
    {
        return \mb_strlen($body) <= self::MAX_BODY_LENGTH
            ? $body
            : \mb_substr($body, 0, self::MAX_BODY_LENGTH) . '...(truncated)';
    }
}
