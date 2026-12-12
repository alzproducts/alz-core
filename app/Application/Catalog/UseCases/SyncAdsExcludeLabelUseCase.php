<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\AdsExclude\AdsExcludeLabelChangeDTO;
use App\Application\Catalog\AdsExclude\AdsExcludeRuleParams;
use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Contracts\Catalog\AdsExcludeLabelQueryRepositoryInterface;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Sets custom_label_3 to Ads Exclude on products that lose money on PMax, and clears it on every other active product,
 * so a product that recovers is released. The theme feed turns the label into excluded_destination.
 *
 * The rule is judged over the London months before the first of the current month, so its decision changes monthly;
 * the job runs daily only so that a lost or overwritten label write is corrected the next morning.
 *
 * @extends AbstractDriftSyncUseCase<AdsExcludeLabelChangeDTO>
 */
final readonly class SyncAdsExcludeLabelUseCase extends AbstractDriftSyncUseCase
{
    private const string BUSINESS_TIMEZONE = 'Europe/London';

    public function __construct(
        private AdsExcludeLabelQueryRepositoryInterface $queryRepo,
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

    /** @return list<AdsExcludeLabelChangeDTO> */
    #[Override]
    protected function fetchDrift(): array
    {
        return $this->queryRepo->findChanges(new DateTimeImmutable('midnight first day of this month', new DateTimeZone(self::BUSINESS_TIMEZONE)));
    }

    #[Override]
    protected function dispatchOne(object $item): void
    {
        /** @var AdsExcludeLabelChangeDTO $item */
        $this->dispatcher->dispatchLabelUpdate(
            $item->productId,
            CustomLabelField::AdsExclude,
            $item->exclude ? AdsExcludeRuleParams::LABEL : null,
        );
    }

    #[Override]
    protected function syncName(): string
    {
        return 'SyncAdsExcludeLabel';
    }

    #[Override]
    protected function countKey(object $item): string
    {
        /** @var AdsExcludeLabelChangeDTO $item */
        return $item->exclude ? 'tagged' : 'released';
    }
}
