<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Application\Contracts\ProductSearchFeedProcessorInterface;
use App\Application\Contracts\RemoteStorageInterface;
use App\Application\Feeds\ProductSearchFeedProcessingResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedFeedDataException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use XMLReader;

final readonly class DoofinderFeedProcessor implements ProductSearchFeedProcessorInterface
{
    private const string SERVICE_NAME = 'Doofinder Feed';
    private const int HTTP_TIMEOUT_SECONDS = 120;
    private const int MAX_REDIRECT_DEPTH = 5;

    public function __construct(
        private RemoteStorageInterface $storage,
        private LoggerInterface $logger,
        private DoofinderItemTransformer $itemTransformer,
        private string $tempDirectory,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws RuntimeException When HTTP client encounters unexpected errors (Guzzle internals, SSL, etc.)
     */
    public function process(string $sourceUrl, string $outputPath): ProductSearchFeedProcessingResult
    {
        $startTime = \microtime(true);
        $this->logger->info('Starting feed processing', ['service' => self::SERVICE_NAME, 'source_url' => $sourceUrl]);

        $sourceXml = $this->fetchSourceFeed($sourceUrl);
        $tempFilePath = $this->transformFeedToTempFile($sourceXml);
        unset($sourceXml);

        $stats = $this->uploadAndCleanup($tempFilePath, $outputPath);

        return $this->buildResult($stats, $startTime);
    }

    /**
     * @return array{itemsProcessed: int, titlesSubstituted: int}
     *
     * @throws MalformedFeedDataException When temp file cannot be read or stats are invalid
     * @throws StorageOperationFailedException On upload failure
     */
    private function uploadAndCleanup(string $tempFilePath, string $outputPath): array
    {
        try {
            $transformedXml = \file_get_contents($tempFilePath);
            if ($transformedXml === false) {
                throw new MalformedFeedDataException(feedName: self::SERVICE_NAME, reason: 'Failed to read transformed feed from temp file');
            }

            $stats = self::extractStatsFromTempFile($tempFilePath);
            $this->storage->put($outputPath, $transformedXml);
            unset($transformedXml);

            return $stats;
        } finally {
            self::safeUnlink($tempFilePath);
            self::safeUnlink($tempFilePath . '.stats');
        }
    }

    /**
     * @param array{itemsProcessed: int, titlesSubstituted: int} $stats
     */
    private function buildResult(array $stats, float $startTime): ProductSearchFeedProcessingResult
    {
        $durationSeconds = \microtime(true) - $startTime;

        $this->logger->info('Feed processing completed', [
            'service' => self::SERVICE_NAME,
            'items_processed' => $stats['itemsProcessed'],
            'titles_substituted' => $stats['titlesSubstituted'],
            'duration_seconds' => \round($durationSeconds, 2),
        ]);

        return new ProductSearchFeedProcessingResult(
            itemsProcessed: $stats['itemsProcessed'],
            titlesSubstituted: $stats['titlesSubstituted'],
            durationSeconds: $durationSeconds,
        );
    }

    /**
     * @throws ExternalServiceUnavailableException When feed cannot be fetched or redirect limit exceeded
     * @throws RuntimeException When HTTP client cannot be resolved (container misconfiguration)
     */
    private function fetchSourceFeed(string $sourceUrl, int $redirectDepth = 0): string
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

        return $this->fetchSourceFeed($redirectUrl, $redirectDepth + 1);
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

    /**
     * @throws MalformedFeedDataException When XML is invalid or missing required structure
     */
    private function transformFeedToTempFile(string $sourceXml): string
    {
        $reader = $this->createXmlReader($sourceXml);
        $tempPath = $this->tempDirectory . '/doofinder-feed-' . Str::uuid()->toString() . '.xml';
        $handle = $this->openTempFile($tempPath, $reader);

        $itemsProcessed = 0;
        $titlesSubstituted = 0;
        $isFirstItem = true;

        try {
            while ($reader->read()) {
                $outcome = $this->processNode($reader, $handle, $isFirstItem);

                if ($outcome !== null) {
                    $itemsProcessed++;
                    $titlesSubstituted += $outcome === DoofinderItemOutcome::TitleSubstituted ? 1 : 0;
                    $isFirstItem = $isFirstItem && $outcome === DoofinderItemOutcome::Unreadable;
                }
            }

            $this->validateFeedNotEmpty($isFirstItem);
        } catch (Throwable $e) {
            $this->cleanupOnError($handle, $reader, $tempPath);
            throw $this->wrapException($e);
        }

        \fclose($handle);
        $reader->close();

        self::writeProcessingStats($tempPath, $itemsProcessed, $titlesSubstituted);

        return $tempPath;
    }

    /**
     * @throws MalformedFeedDataException When XML cannot be parsed
     */
    private function createXmlReader(string $sourceXml): XMLReader
    {
        try {
            return XMLReader::fromString($sourceXml, encoding: 'UTF-8');
        } catch (Throwable $e) {
            throw new MalformedFeedDataException(
                feedName: self::SERVICE_NAME,
                reason: 'Failed to parse XML: ' . $e->getMessage(),
                previous: $e,
            );
        }
    }

    /**
     * @return resource
     *
     * @throws MalformedFeedDataException When temp file cannot be created
     */
    private function openTempFile(string $tempPath, XMLReader $reader): mixed
    {
        try {
            $handle = \fopen($tempPath, 'wb');
        } catch (Throwable $e) {
            $reader->close();

            throw self::tempFileCreationFailed($tempPath, $e);
        }

        if ($handle === false) {
            $reader->close();

            throw self::tempFileCreationFailed($tempPath);
        }

        return $handle;
    }

    private static function tempFileCreationFailed(string $tempPath, ?Throwable $previous = null): MalformedFeedDataException
    {
        return new MalformedFeedDataException(
            feedName: self::SERVICE_NAME,
            reason: "Failed to create temp file for feed processing: {$tempPath}",
            previous: $previous,
        );
    }

    /**
     * @param resource $handle
     *
     * @throws MalformedFeedDataException When item transformation fails
     */
    private function processNode(XMLReader $reader, mixed $handle, bool $isFirstItem): ?DoofinderItemOutcome
    {
        if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'item') {
            return $this->processItemNode($reader, $handle, $isFirstItem);
        }

        $this->writeNonItemNode($reader, $handle);

        return null;
    }

    /**
     * @param resource $handle
     *
     * @throws MalformedFeedDataException When item validation or transformation fails
     */
    private function processItemNode(XMLReader $reader, mixed $handle, bool $isFirstItem): DoofinderItemOutcome
    {
        $itemXml = $reader->readOuterXml();

        if ($itemXml === '') {
            return DoofinderItemOutcome::Unreadable;
        }

        if ($isFirstItem) {
            $this->itemTransformer->validateFirstItem($itemXml);
        }

        $transformedItem = $this->itemTransformer->transform($itemXml);
        \fwrite($handle, $transformedItem->xml);

        // Skip to next sibling (readOuterXml doesn't advance cursor past element)
        $reader->next();

        return DoofinderItemOutcome::fromTransformedItem($transformedItem);
    }

    /**
     * @param resource $handle
     */
    private function writeNonItemNode(XMLReader $reader, mixed $handle): void
    {
        $chunk = match ($reader->nodeType) {
            XMLReader::ELEMENT => self::getOpeningTag($reader),
            XMLReader::END_ELEMENT => "</{$reader->localName}>",
            XMLReader::TEXT, XMLReader::CDATA => \htmlspecialchars($reader->value, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            XMLReader::XML_DECLARATION => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n",
            default => null,
        };

        if ($chunk !== null) {
            \fwrite($handle, $chunk);
        }
    }

    /**
     * @throws MalformedFeedDataException When feed is empty
     */
    private function validateFeedNotEmpty(bool $isFirstItem): void
    {
        if ($isFirstItem) {
            throw new MalformedFeedDataException(
                feedName: self::SERVICE_NAME,
                reason: 'Feed contains no items - cannot process empty feed',
            );
        }
    }

    /**
     * @param resource $handle
     */
    private function cleanupOnError(mixed $handle, XMLReader $reader, string $tempPath): void
    {
        \fclose($handle);
        $reader->close();
        self::safeUnlink($tempPath);
        self::safeUnlink($tempPath . '.stats');
    }

    private function wrapException(Throwable $e): MalformedFeedDataException
    {
        if ($e instanceof MalformedFeedDataException) {
            return $e;
        }

        return new MalformedFeedDataException(
            feedName: self::SERVICE_NAME,
            reason: "XML processing error: {$e->getMessage()}",
            previous: $e,
        );
    }

    /**
     * @throws MalformedFeedDataException When stats cannot be encoded
     */
    private static function writeProcessingStats(string $tempPath, int $itemsProcessed, int $titlesSubstituted): void
    {
        $statsPath = $tempPath . '.stats';

        try {
            $statsJson = \json_encode(\compact('itemsProcessed', 'titlesSubstituted'), JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            self::safeUnlink($tempPath);

            throw new MalformedFeedDataException(
                feedName: self::SERVICE_NAME,
                reason: 'Failed to encode processing stats',
                previous: $e,
            );
        }

        \file_put_contents($statsPath, $statsJson);
    }

    /**
     * @return array{itemsProcessed: int, titlesSubstituted: int}
     *
     * @throws MalformedFeedDataException When stats file cannot be read or parsed
     */
    private static function extractStatsFromTempFile(string $tempFilePath): array
    {
        $statsPath = $tempFilePath . '.stats';
        $statsJson = \file_get_contents($statsPath);

        if ($statsJson === false) {
            throw new MalformedFeedDataException(
                feedName: self::SERVICE_NAME,
                reason: "Failed to read stats file: {$statsPath}",
            );
        }

        try {
            /** @var array{itemsProcessed: int, titlesSubstituted: int} $stats */
            $stats = \json_decode($statsJson, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new MalformedFeedDataException(
                feedName: self::SERVICE_NAME,
                reason: "Failed to decode stats JSON: {$statsPath}",
                previous: $e,
            );
        }

        self::safeUnlink($statsPath);

        return $stats;
    }

    private static function safeUnlink(string $path): void
    {
        if (\file_exists($path)) {
            \unlink($path);
        }
    }

    private static function getOpeningTag(XMLReader $reader): string
    {
        $tag = '<' . $reader->localName;

        if ($reader->hasAttributes) {
            while ($reader->moveToNextAttribute()) {
                $tag .= ' ' . $reader->name . '="' . \htmlspecialchars($reader->value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"';
            }
            $reader->moveToElement();
        }

        if ($reader->isEmptyElement) {
            $tag .= '/>';
        } else {
            $tag .= '>';
        }

        return $tag;
    }
}
