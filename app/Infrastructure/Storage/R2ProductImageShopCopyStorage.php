<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Psr\Log\LoggerInterface;

final readonly class R2ProductImageShopCopyStorage implements ProductImageShopCopyStorageInterface
{
    private const int LINK_MINUTES = 15;

    private S3StorageClient $storage;

    public function __construct(FilesystemFactory $filesystemFactory, LoggerInterface $logger)
    {
        $this->storage = new S3StorageClient('r2', $filesystemFactory, $logger);
    }

    /**
     * {@inheritDoc}
     *
     * @throws StorageOperationFailedException
     */
    public function store(Uuid $imageId, string $contents): string
    {
        $key = self::key($imageId);

        $this->storage->put($key, $contents);

        return $key;
    }

    /**
     * {@inheritDoc}
     *
     * @throws StorageOperationFailedException
     */
    public function temporaryUrl(Uuid $imageId): string
    {
        return $this->storage->temporaryUrl(self::key($imageId), \now()->addMinutes(self::LINK_MINUTES)->toDateTimeImmutable());
    }

    /**
     * {@inheritDoc}
     *
     * @throws StorageOperationFailedException
     */
    public function delete(Uuid $imageId): void
    {
        $this->storage->delete(self::key($imageId));
    }

    /**
     * intentional: safe as a path, because Uuid accepts nothing but a UUID.
     *
     * @psalm-taint-escape file
     */
    private static function key(Uuid $imageId): string
    {
        return "products/{$imageId->value}/product.jpg";
    }
}
