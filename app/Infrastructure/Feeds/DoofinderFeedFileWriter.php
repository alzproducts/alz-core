<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Domain\Exceptions\Data\MalformedFeedDataException;
use Illuminate\Support\Str;
use JsonException;
use Throwable;
use XMLReader;

final readonly class DoofinderFeedFileWriter
{
    private const string SERVICE_NAME = DoofinderFeedProcessor::SERVICE_NAME;

    public function __construct(
        private DoofinderItemTransformer $itemTransformer,
        private string $tempDirectory,
    ) {}

    /**
     * @throws MalformedFeedDataException When XML is invalid or missing required structure
     */
    public function writeToTempFile(string $sourceXml): string
    {
        $reader = $this->createXmlReader($sourceXml);
        $tempPath = $this->tempDirectory . '/doofinder-feed-' . Str::uuid()->toString() . '.xml';
        $handle = $this->openTempFile($tempPath, $reader);

        try {
            $this->writeItemsAndStats($reader, $handle, $tempPath);
        } catch (Throwable $e) {
            $this->cleanupOnError($handle, $reader, $tempPath);
            throw $this->wrapException($e);
        }

        \fclose($handle);
        $reader->close();

        return $tempPath;
    }

    /**
     * @param resource $handle
     *
     * @throws MalformedFeedDataException When an item is invalid, the feed is empty or stats cannot be encoded
     */
    private function writeItemsAndStats(XMLReader $reader, mixed $handle, string $tempPath): void
    {
        $itemsProcessed = 0;
        $titlesSubstituted = 0;
        $isFirstItem = true;

        while ($reader->read()) {
            $outcome = $this->processNode($reader, $handle, $isFirstItem);

            if ($outcome !== null) {
                $itemsProcessed++;
                $titlesSubstituted += $outcome === DoofinderItemOutcome::TitleSubstituted ? 1 : 0;
                $isFirstItem = $isFirstItem && $outcome === DoofinderItemOutcome::Unreadable;
            }
        }

        $this->validateFeedNotEmpty($isFirstItem);
        self::writeProcessingStats($tempPath, $itemsProcessed, $titlesSubstituted);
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
