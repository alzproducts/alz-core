<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Feeds\ProductSearchFeedProcessingResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedFeedDataException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use RuntimeException;

interface ProductSearchFeedProcessorInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     * @throws MalformedFeedDataException
     * @throws StorageOperationFailedException
     * @throws RuntimeException
     */
    public function process(string $sourceUrl, string $outputPath): ProductSearchFeedProcessingResult;
}
