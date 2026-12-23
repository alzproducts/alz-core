<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\ProductImageWithoutMasterDTO;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;

/**
 * Queues an import for every ShopWired image without a master, so a run after a stopped one continues from there.
 * An image whose import failed waits for the first run of the next day.
 */
final readonly class ImportMissingMastersUseCase
{
    public const int DOWNLOADS_PER_SECOND = 2;

    private const string BUSINESS_TIMEZONE = 'Europe/London';

    public function __construct(
        private ProductImageImportRepositoryInterface $images,
        private CatalogSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(DateTimeImmutable $now): void
    {
        $this->logger->info('Importing product images that have no master');

        $images = $this->images->withoutMaster();
        $due = self::due($images, $now);

        foreach ($due as $index => $image) {
            // intentional: spread out, because the download limit alone would make every waiting job retry each few seconds.
            $this->dispatcher->dispatchImageImport($image->imageId, delaySeconds: \intdiv($index, self::DOWNLOADS_PER_SECOND));
        }

        $this->logger->info('Product image imports queued', ['queued' => \count($due), ...$this->progress($images)]);
    }

    /**
     * @param list<ProductImageWithoutMasterDTO> $images
     *
     * @return array{without_master: int, imported: int, waiting: int, failed: int}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function progress(array $images): array
    {
        $failed = \count(\array_filter($images, static fn(ProductImageWithoutMasterDTO $image): bool => $image->importFailedAt !== null));

        return [
            'without_master' => \count($images),
            'imported' => $this->images->importedCount(),
            'waiting' => \count($images) - $failed,
            'failed' => $failed,
        ];
    }

    /**
     * @param list<ProductImageWithoutMasterDTO> $images
     *
     * @return list<ProductImageWithoutMasterDTO> Those whose import has not failed today
     */
    private static function due(array $images, DateTimeImmutable $now): array
    {
        $today = $now->setTimezone(new DateTimeZone(self::BUSINESS_TIMEZONE))->setTime(0, 0);

        return \array_values(\array_filter(
            $images,
            static fn(ProductImageWithoutMasterDTO $image): bool => $image->importFailedAt === null || $image->importFailedAt < $today,
        ));
    }
}
