<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class DoofinderFeedFetcher
{
    private const string SERVICE_NAME = DoofinderFeedProcessor::SERVICE_NAME;
    private const int HTTP_TIMEOUT_SECONDS = 120;
    private const int MAX_REDIRECT_DEPTH = 5;

    public function __construct(
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException When feed cannot be fetched or redirect limit exceeded
     * @throws RuntimeException When HTTP client cannot be resolved (container misconfiguration)
     */
    public function fetch(string $sourceUrl, int $redirectDepth = 0): string
    {
        $this->validateRedirectDepth($sourceUrl, $redirectDepth);

        try {
            return $this->fetchAndFollowRedirects($sourceUrl, $redirectDepth);
        } catch (ConnectionException $e) {
            $this->logger->error('Feed connection failed', [
                'service' => self::SERVICE_NAME,
                'url' => $sourceUrl,
                'error' => $e->getMessage(),
            ]);

            throw new ExternalServiceUnavailableException(
                serviceName: self::SERVICE_NAME,
                retryAfter: 300,
                previous: $e,
            );
        }
    }

    /**
     * @throws ExternalServiceUnavailableException When redirect limit exceeded
     */
    private function validateRedirectDepth(string $sourceUrl, int $redirectDepth): void
    {
        if ($redirectDepth < self::MAX_REDIRECT_DEPTH) {
            return;
        }

        $this->logger->error('Max redirect depth exceeded', [
            'service' => self::SERVICE_NAME,
            'url' => $sourceUrl,
            'max_depth' => self::MAX_REDIRECT_DEPTH,
        ]);

        throw new ExternalServiceUnavailableException(
            serviceName: self::SERVICE_NAME,
            retryAfter: 300,
        );
    }

    /**
     * @throws ExternalServiceUnavailableException When feed cannot be fetched
     * @throws ConnectionException When connection fails (caught by caller)
     * @throws RuntimeException When HTTP client encounters unexpected errors
     */
    private function fetchAndFollowRedirects(string $sourceUrl, int $redirectDepth): string
    {
        /** @psalm-suppress TaintedSSRF The start URL is ours (config/feeds.php). We trust the feed host to name where its file is, which is on another host, up to MAX_REDIRECT_DEPTH. */
        $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)->get($sourceUrl);

        if ($response->failed()) {
            $this->throwFeedUnavailable('Feed fetch failed', $sourceUrl, $response->status());
        }

        $body = $response->body();
        $redirectUrl = self::extractMetaRefreshUrl($body);

        if ($redirectUrl !== null) {
            return $this->followRedirect($sourceUrl, $redirectUrl, $redirectDepth);
        }

        return $body;
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    private function throwFeedUnavailable(string $reason, string $url, ?int $status = null): never
    {
        $this->logger->error($reason, \array_filter([
            'service' => self::SERVICE_NAME,
            'url' => $url,
            'status' => $status,
        ], static fn(mixed $v): bool => $v !== null));

        throw new ExternalServiceUnavailableException(serviceName: self::SERVICE_NAME, retryAfter: 300);
    }

    /**
     * @throws ExternalServiceUnavailableException When feed cannot be fetched
     * @throws RuntimeException When HTTP client encounters unexpected errors
     */
    private function followRedirect(string $originalUrl, string $redirectUrl, int $redirectDepth): string
    {
        $this->logger->debug('Following meta-refresh redirect', [
            'service' => self::SERVICE_NAME,
            'original_url' => $originalUrl,
            'redirect_url' => $redirectUrl,
        ]);

        return $this->fetch($redirectUrl, $redirectDepth + 1);
    }

    private static function extractMetaRefreshUrl(string $html): ?string
    {
        if (!\str_starts_with(\mb_trim($html), '<!DOCTYPE') && !\str_starts_with(\mb_trim($html), '<html')) {
            return null;
        }

        if (\preg_match('/http-equiv=["\']refresh["\'][^>]*content=["\'][^"\']*url=[\'"]?([^"\'>\s]+)/i', $html, $matches) === 1) {
            return \html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }
}
