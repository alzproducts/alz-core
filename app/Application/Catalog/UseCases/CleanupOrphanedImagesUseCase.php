<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\OrphanedProductImageRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;

/**
 * Gives images that nobody has used for two years a clean-up date, and queues the deletion of those whose date has come.
 */
final readonly class CleanupOrphanedImagesUseCase
{
    public const string UNUSED_FOR = '2 years';

    private const string NOTICE = '1 month';

    private const string BUSINESS_TIMEZONE = 'Europe/London';

    public function __construct(
        private OrphanedProductImageRepositoryInterface $images,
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
        $this->logger->info('Looking for orphaned product images');

        $unusedSince = $now->modify('-' . self::UNUSED_FOR);
        $cancelled = $this->images->cancelCleanups($unusedSince);
        $scheduled = $this->images->scheduleCleanups($unusedSince, self::cleanupDate($now));
        $due = $this->images->dueForCleanup($now);

        foreach ($due as $imageId) {
            $this->dispatcher->dispatchOrphanedImageCleanup($imageId);
        }

        $this->logger->info('Orphaned product images sorted', ['cancelled' => $cancelled, 'scheduled' => $scheduled, 'due' => \count($due)]);
    }

    /**
     * intentional: the start of the day, so that next month's run finds the date passed whatever second it starts in.
     */
    private static function cleanupDate(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->setTimezone(new DateTimeZone(self::BUSINESS_TIMEZONE))->setTime(0, 0)->modify('+' . self::NOTICE);
    }
}
