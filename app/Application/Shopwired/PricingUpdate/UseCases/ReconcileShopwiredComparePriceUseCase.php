<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class ReconcileShopwiredComparePriceUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private ProductUpdateClientInterface $productUpdateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function execute(IntId $productId): void
    {
        $this->logger->info('Starting ShopWired comparePrice reconciliation', [
            'product_id' => $productId->value,
        ]);

        $productView = $this->productRepo->findDetailedProductView($productId, [ProductInclude::Variations]);

        $target = $productView->uniformRrp()?->toGross();

        // intentional: always pushes; the local compare_price changes only on product sync, not after our own PUT.
        $this->productUpdateClient->updateComparePrice($productView->id->value, $target);
        $this->logger->info('Reconciled ShopWired comparePrice', [
            'product_id' => $productView->id->value, 'new' => $target,
        ]);
    }
}
