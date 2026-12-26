<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\LiveProductImageDTO;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageHealthRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Compares the file that ShopWired serves for an image with the image's record and with the last check.
 */
final readonly class CheckImageHealthUseCase
{
    public function __construct(
        private ProductImageHealthRepositoryInterface $images,
        private ProductImageClientInterface $shopwired,
        private ProductImageFileInspectorInterface $inspector,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws InvalidApiResponseException When the image's URL is not on ShopWired's image host
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Uuid $imageId): void
    {
        $this->logger->info('Checking product image health');

        $image = $this->images->liveImage($imageId);
        if ($image !== null) {
            $this->check($imageId, $image);
        }

        $this->logger->info('Product image health checked', ['live' => $image !== null]);
    }

    /**
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function check(Uuid $imageId, LiveProductImageDTO $image): void
    {
        try {
            $contents = $this->shopwired->download($image->image);
        } catch (ResourceNotAvailableException) {
            $this->report($imageId, $image, 'Live product image is missing from ShopWired');

            return;
        }

        $changes = \array_filter([
            'dimensions' => $this->dimensionChange($image, $contents),
            'file_size' => self::fileSizeChange($image, $contents),
        ]);
        if ($changes !== []) {
            $this->report($imageId, $image, 'Live product image has changed in ShopWired', $changes);
        }

        $this->images->recordFileSize($imageId, $image->image->id, self::fileSize($contents));
    }

    /**
     * @param array<string, array<string, mixed>> $changes
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function report(Uuid $imageId, LiveProductImageDTO $image, string $message, array $changes = []): void
    {
        // intentional: read again, because an image replaced during the download has a new file and loses this one.
        if ($this->images->liveImage($imageId)?->image->id !== $image->image->id) {
            return;
        }

        $this->logger->warning($message, [
            'image_id' => $imageId->value,
            'product_id' => $image->productId->value,
            'shopwired_image_id' => $image->image->id,
            ...$changes,
        ]);
    }

    /**
     * @return array{recorded: array{int, int}, found: array{int, int}|string}|null Found holds the reason when the file cannot be read
     */
    private function dimensionChange(LiveProductImageDTO $image, string $contents): ?array
    {
        if ($image->recordedSize === null) {
            return null;
        }

        try {
            $file = $this->inspector->inspect($contents);
            $found = [$file->width, $file->height];
        } catch (ValidationFailedException $e) {
            $found = $e->reason;
        }

        return $found === $image->recordedSize ? null : ['recorded' => $image->recordedSize, 'found' => $found];
    }

    /**
     * @return array{last_check: int, found: int}|null
     */
    private static function fileSizeChange(LiveProductImageDTO $image, string $contents): ?array
    {
        $found = self::fileSize($contents);

        return $image->lastFileSize === null || $found === $image->lastFileSize ? null : ['last_check' => $image->lastFileSize, 'found' => $found];
    }

    private static function fileSize(string $contents): int
    {
        return \mb_strlen($contents, '8bit');
    }
}
