<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;

final readonly class CheckExpiredSalesUseCase
{
    private const string BUSINESS_TIMEZONE = 'Europe/London';

    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private UpdateProductSellingPricesUseCase $updatePricesUseCase,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{checked: int, removed: int, failed: int}
     *
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    public function execute(): array
    {
        $this->logger->info('Checking for expired sales');

        $views = $this->productRepository->findProductViewsOnSale();
        $removed = 0;
        $failed = 0;
        $today = new DateTimeImmutable('today', new DateTimeZone(self::BUSINESS_TIMEZONE));

        foreach ($views as $view) {
            $reason = $this->evaluateRemovalConditions($view, $today);

            if ($reason === null) {
                continue;
            }

            $onSaleSkus = $view->allOnSaleSkus();
            if ($onSaleSkus === []) {
                $this->logger->warning('Cannot auto-remove sale: product has no on-sale SKUs', [
                    'product_id' => $view->id->value,
                    'reason' => $reason->value,
                ]);
                $failed++;

                continue;
            }

            try {
                $this->removeSale($onSaleSkus, $reason);
                $removed++;

                $this->logger->info('Auto-removed product from sale', [
                    'product_id' => $view->id->value,
                    'skus' => \array_map(static fn(Sku $s): string => $s->value, $onSaleSkus),
                    'reason' => $reason->value,
                ]);
            } catch (ResourceNotFoundException|InvalidApiResponseException|ExternalServiceUnavailableException|DatabaseOperationFailedException|DuplicateRecordException|RecordNotFoundException|InvalidCustomFieldValueException|ValidationFailedException $e) {
                $failed++;

                $this->logger->error('Failed to auto-remove product from sale', [
                    'product_id' => $view->id->value,
                    'skus' => \array_map(static fn(Sku $s): string => $s->value, $onSaleSkus),
                    'reason' => $reason->value,
                    'exception' => $e instanceof ValidationFailedException ? $e->reason : $e->getMessage(),
                ]);
            }
        }

        $this->logger->info('Expired sales check completed', [
            'checked' => \count($views),
            'removed' => $removed,
            'failed' => $failed,
        ]);

        return [
            'checked' => \count($views),
            'removed' => $removed,
            'failed' => $failed,
        ];
    }

    private function evaluateRemovalConditions(ProductView $view, DateTimeImmutable $today): ?SaleRemovalReason
    {
        if (! $view->isActive) {
            return SaleRemovalReason::ProductInactive;
        }

        if ($this->hasSaleRunPastItsLastDay($view, $today)) {
            return SaleRemovalReason::EndDateReached;
        }

        if ($view->stockLevel->availableStock <= 0 && $view->hasCustomField('discontinued')) {
            return SaleRemovalReason::OutOfStockDiscontinued;
        }

        return $this->evaluateStockThreshold($view);
    }

    private function hasSaleRunPastItsLastDay(ProductView $view, DateTimeImmutable $today): bool
    {
        $field = $view->getCustomField(SaleCustomField::DateEnd->value);

        if (! $field instanceof StringCustomFieldValue || $field->value === '') {
            return false;
        }

        try {
            $lastSaleDay = new DateTimeImmutable($field->value, new DateTimeZone(self::BUSINESS_TIMEZONE));

            return $lastSaleDay < $today;
        } catch (DateMalformedStringException) {
            return false;
        }
    }

    private function evaluateStockThreshold(ProductView $view): ?SaleRemovalReason
    {
        $field = $view->getCustomField(SaleCustomField::EndsStock->value);

        if (! $field instanceof StringCustomFieldValue || ! \is_numeric($field->value)) {
            return null;
        }

        return $view->stockLevel->availableStock <= (int) $field->value
            ? SaleRemovalReason::SaleUnitsSold
            : null;
    }

    /**
     * @param list<Sku> $skus
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws ValidationFailedException
     * @throws MissingRequiredDataException
     */
    private function removeSale(array $skus, SaleRemovalReason $reason): void
    {
        $commands = \array_map(
            static fn(Sku $sku): UpdatePriceCommand => new UpdatePriceCommand(
                sku: $sku,
                salePrice: Money::inclusive(0),
            ),
            $skus,
        );

        $this->updatePricesUseCase->execute(
            skuUpdates: $commands,
            saleSettings: SaleSettings::forRemoval($reason),
        );
    }
}
