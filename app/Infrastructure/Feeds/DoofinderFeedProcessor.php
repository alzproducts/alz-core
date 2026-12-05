<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Application\Contracts\ProductSearchFeedProcessorInterface;
use App\Application\Contracts\RemoteStorageInterface;
use App\Application\Feeds\ProductSearchFeedProcessingResult;
use App\Domain\Exceptions\Data\MalformedFeedDataException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class DoofinderFeedProcessor implements ProductSearchFeedProcessorInterface
{
    public const string SERVICE_NAME = 'Doofinder Feed';

    private DoofinderFeedFetcher $fetcher;

    private DoofinderFeedFileWriter $fileWriter;

    public function __construct(
        private RemoteStorageInterface $storage,
        private LoggerInterface $logger,
        DoofinderItemTransformer $itemTransformer,
        string $tempDirectory,
    ) {
        $this->fetcher = new DoofinderFeedFetcher($logger);
        $this->fileWriter = new DoofinderFeedFileWriter($itemTransformer, $tempDirectory);
    }

    /**
     * {@inheritDoc}
     *
     * @throws RuntimeException When HTTP client encounters unexpected errors (Guzzle internals, SSL, etc.)
     */
    public function process(string $sourceUrl, string $outputPath): ProductSearchFeedProcessingResult
    {
        $startTime = \microtime(true);
        $this->logger->info('Starting feed processing', ['service' => self::SERVICE_NAME, 'source_url' => $sourceUrl]);

        $sourceXml = $this->fetcher->fetch($sourceUrl);
        $tempFilePath = $this->fileWriter->writeToTempFile($sourceXml);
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
}
