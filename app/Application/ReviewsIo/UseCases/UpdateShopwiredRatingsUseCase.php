<?php

declare(strict_types=1);

namespace App\Application\ReviewsIo\UseCases;

use App\Application\Catalog\Commands\ProductRatingChangeCommand;
use App\Application\Contracts\ReviewsIo\ChangedRatingQueryRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\ReviewsIo\Results\RatingsUpdateResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class UpdateShopwiredRatingsUseCase
{
    private const string FIELD_AVERAGE_RATING = 'average_rating';
    private const string FIELD_NUM_RATINGS = 'num_ratings';

    public function __construct(
        private ChangedRatingQueryRepositoryInterface $ratingRepository,
        private ProductUpdateClientInterface $updateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotAvailableException
     */
    public function execute(): RatingsUpdateResult
    {
        $this->logger->info('Starting ShopWired ratings update');
        $changedProducts = $this->ratingRepository->getProductsWithChangedRatings();

        if ($changedProducts === []) {
            $this->logger->info('No products with changed ratings');

            return new RatingsUpdateResult(0, 0, 0, 0);
        }

        $this->logger->info('Found products with changed ratings', ['count' => \count($changedProducts)]);

        return $this->updateProductsAndReport($changedProducts);
    }

    /**
     * @param list<ProductRatingChangeCommand> $changedProducts
     *
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function updateProductsAndReport(array $changedProducts): RatingsUpdateResult
    {
        [$updated, $failed, $failedProductIds] = $this->applyUpdates($changedProducts);

        $this->logger->info('ShopWired ratings update completed', [
            'processed' => \count($changedProducts),
            'updated' => $updated,
            'skipped' => 0,
            'failed' => $failed,
        ]);

        return new RatingsUpdateResult(
            processed: \count($changedProducts),
            updated: $updated,
            skipped: 0,
            failed: $failed,
            failedProductIds: $failedProductIds,
        );
    }

    /**
     * @param list<ProductRatingChangeCommand> $changedProducts
     *
     * @return array{int<0, max>, int<0, max>, list<int>}
     *
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function applyUpdates(array $changedProducts): array
    {
        $updated = 0;
        $failed = 0;
        /** @var list<int> $failedProductIds */
        $failedProductIds = [];

        foreach ($changedProducts as $change) {
            try {
                $this->updateClient->updateCustomFields($change->productId->value, [
                    self::FIELD_AVERAGE_RATING => $change->newAverageRating,
                    self::FIELD_NUM_RATINGS => (string) $change->newNumRatings,
                ]);
                $updated++;
            } catch (ResourceNotAvailableException) {
                $this->logger->warning('Product not available in ShopWired', ['product_id' => $change->productId->value]);
                $failed++;
                $failedProductIds[] = $change->productId->value;
            }
        }

        return [$updated, $failed, $failedProductIds];
    }
}
