<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\StaleProductImageDTO;
use App\Application\Catalog\Enums\ProductImageStep;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\StaleProductImageQueryRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Takes staff-uploaded masters the rest of the way to the shop when the settings changed or a step was lost.
 *
 * @extends AbstractDriftSyncUseCase<StaleProductImageDTO>
 */
final readonly class RefreshStaleShopCopiesUseCase extends AbstractDriftSyncUseCase
{
    private const int UNFINISHED_AFTER_HOURS = 1;

    public function __construct(
        private StaleProductImageQueryRepositoryInterface $staleImages,
        private CatalogSyncDispatcherInterface $dispatcher,
        LoggerInterface $logger,
    ) {
        parent::__construct($logger);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidEnumValueException
     */
    public function execute(): void
    {
        $this->logger->info("{$this->syncName()}: checking for drift");

        $this->process();
    }

    /** @return list<StaleProductImageDTO> */
    #[Override]
    protected function fetchDrift(): array
    {
        return $this->staleImages->staleImages(
            ImageOutputSettings::current()->version,
            new DateTimeImmutable('-' . self::UNFINISHED_AFTER_HOURS . ' hours'),
        );
    }

    #[Override]
    protected function dispatchOne(object $item): void
    {
        /** @var StaleProductImageDTO $item */
        match ($item->missingStep) {
            ProductImageStep::MakeShopCopy => $this->dispatcher->dispatchShopCopyUpdate($item->imageId),
            ProductImageStep::UploadToShopwired => $this->dispatcher->dispatchShopCopyUpload($item->imageId, $item->productId),
        };
    }

    #[Override]
    protected function syncName(): string
    {
        return 'RefreshStaleShopCopies';
    }

    #[Override]
    protected function countKey(object $item): string
    {
        /** @var StaleProductImageDTO $item */
        return $item->missingStep->value;
    }
}
