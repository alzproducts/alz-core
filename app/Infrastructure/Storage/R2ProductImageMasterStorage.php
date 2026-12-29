<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Application\Catalog\DTOs\StoredProductImageMasterDTO;
use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Contracts\Catalog\ProductImageMasterStorageInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;
use Webmozart\Assert\Assert;

final readonly class R2ProductImageMasterStorage implements ProductImageMasterStorageInterface
{
    private const string DISK = 'r2';

    /** The bucket lock covers this prefix. */
    private const string KEY_PREFIX = 'masters';

    private const string WRITE_OPERATION = 'put_new';

    public function __construct(
        private FilesystemFactory $filesystemFactory,
        private LoggerInterface $logger,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws StorageOperationFailedException
     */
    public function store(Uuid $imageId, ProductImageMasterFormat $format, string $contents): StoredProductImageMasterDTO
    {
        [$extension, $contentType] = match ($format) {
            ProductImageMasterFormat::Jpeg => ['jpg', 'image/jpeg'],
            ProductImageMasterFormat::Png => ['png', 'image/png'],
        };

        // intentional: a new UUID per attempt, because the bucket lock keeps the key of a run that stopped before recording it.
        $masterId = new Uuid(Str::uuid7()->toString());
        $key = \sprintf('%s/%s/%s.%s', self::KEY_PREFIX, $imageId->value, $masterId->value, $extension);

        $this->putNew($key, $contents, $contentType);

        return new StoredProductImageMasterDTO($masterId, $key);
    }

    /**
     * @throws StorageOperationFailedException
     */
    private function putNew(string $key, string $contents, string $contentType): void
    {
        $disk = $this->filesystemFactory->disk(self::DISK);
        Assert::isInstanceOf($disk, AwsS3V3Adapter::class);

        try {
            // intentional: the S3 client, because Storage::put() drops IfNoneMatch and would overwrite.
            $disk->getClient()->putObject([
                'Bucket' => Config::string('filesystems.disks.' . self::DISK . '.bucket'),
                'Key' => $key,
                'Body' => $contents,
                'ContentType' => $contentType,
                'IfNoneMatch' => '*',
            ]);
        } catch (Throwable $e) {
            throw $this->storageFailure($key, $e);
        }
    }

    private function storageFailure(string $key, Throwable $e): StorageOperationFailedException
    {
        $this->logger->error('Storage operation failed', [
            'service' => 'R2 Storage',
            'operation' => self::WRITE_OPERATION,
            'disk' => self::DISK,
            'path' => $key,
            'error' => $e->getMessage(),
            'exception_class' => $e::class,
        ]);

        return new StorageOperationFailedException(self::WRITE_OPERATION, $key, $e->getMessage(), $e);
    }
}
