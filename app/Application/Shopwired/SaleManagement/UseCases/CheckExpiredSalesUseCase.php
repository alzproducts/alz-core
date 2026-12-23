<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\SkippedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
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
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;

final readonly class CheckExpiredSalesUseCase
{
    private const string BUSINESS_TIMEZONE = SaleSettings::DATE_TIMEZONE;

    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private SaleSettingsRepositoryInterface $saleSettingsRepository,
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
        $today = new DateTimeImmutable('today', new DateTimeZone(self::BUSINESS_TIMEZONE));
        $counts = ['checked' => \count($views), 'removed' => 0, 'failed' => 0];

        foreach ($views as $view) {
            $outcome = $this->checkView($view, $today);
            if ($outcome !== null) {
                $counts[$outcome]++;
            }
        }

        $this->logger->info('Expired sales check completed', $counts);

        return $counts;
    }

    /**
     * @return 'removed'|'failed'|null null when the product stays on sale
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    private function checkView(ProductView $view, DateTimeImmutable $today): ?string
    {
        $settings = $this->saleSettingsRepository->findByProduct($view->id);
        $lastSaleDay = self::lastSaleDay($view, $settings);
        $stockLimit = $settings !== null ? $settings->saleEndsStock : self::copiedStockLimit($view);
        $reason = self::evaluateRemovalConditions($view, $lastSaleDay !== false ? $lastSaleDay : null, $stockLimit, $today);

        if ($reason === null && $lastSaleDay === false) {
            $this->logger->warning('Cannot check sale end date: it is not a valid date', [
                'product_id' => $view->id->value,
            ]);

            return 'failed';
        }

        return $reason === null ? null : $this->removeFromSale($view, $reason);
    }

    /**
     * @return 'removed'|'failed'
     *
     * @throws MissingRequiredDataException
     */
    private function removeFromSale(ProductView $view, SaleRemovalReason $reason): string
    {
        $onSaleSkus = $view->allOnSaleSkus();
        $context = [
            'product_id' => $view->id->value,
            'skus' => \array_map(static fn(Sku $s): string => $s->value, $onSaleSkus),
            'reason' => $reason->value,
        ];

        if ($onSaleSkus === []) {
            $this->logger->warning('Cannot auto-remove sale: product has no on-sale SKUs', $context);

            return 'failed';
        }

        return $this->attemptRemoval($onSaleSkus, $reason, $context);
    }

    /**
     * @param non-empty-list<Sku> $onSaleSkus
     * @param array<string, mixed> $context
     *
     * @return 'removed'|'failed'
     *
     * @throws MissingRequiredDataException
     */
    private function attemptRemoval(array $onSaleSkus, SaleRemovalReason $reason, array $context): string
    {
        try {
            $result = $this->removeSale($onSaleSkus, $reason);
        } catch (ResourceNotFoundException|InvalidApiResponseException|ExternalServiceUnavailableException|DatabaseOperationFailedException|DuplicateRecordException|RecordNotFoundException|InvalidCustomFieldValueException|ValidationFailedException $e) {
            $this->logger->error('Failed to auto-remove product from sale', [...$context, 'exception' => $e instanceof ValidationFailedException ? $e->reason : $e->getMessage()]);

            return 'failed';
        }

        return $this->logOutcome($result, $context);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return 'removed'|'failed'
     */
    private function logOutcome(PriceUpdateResult $result, array $context): string
    {
        if (! $result->allSucceeded()) {
            $this->logger->error('Sale removal not confirmed for every SKU', [
                ...$context,
                'not_removed' => self::describeNotRemoved($result),
            ]);

            return 'failed';
        }

        $this->logger->info('Auto-removed product from sale', $context);

        return 'removed';
    }

    /**
     * @return list<array{sku: string|null, reason: string}> sku is null when a whole request failed
     */
    private static function describeNotRemoved(PriceUpdateResult $result): array
    {
        return [
            ...\array_map(
                static fn(SkippedPriceUpdateResult $skip): array => ['sku' => $skip->sku->value, 'reason' => $skip->reason],
                $result->skipped,
            ),
            ...\array_map(
                static fn(FailedPriceUpdateResult $failure): array => ['sku' => $failure->sku?->value, 'reason' => $failure->error],
                [...$result->permanentFailures, ...$result->temporaryFailures],
            ),
        ];
    }

    private static function evaluateRemovalConditions(ProductView $view, ?DateTimeImmutable $lastSaleDay, ?int $stockLimit, DateTimeImmutable $today): ?SaleRemovalReason
    {
        if (! $view->isActive) {
            return SaleRemovalReason::ProductInactive;
        }

        if ($lastSaleDay !== null && $lastSaleDay < $today) {
            return SaleRemovalReason::EndDateReached;
        }

        if ($view->stockLevel->availableStock <= 0 && $view->hasCustomField('discontinued')) {
            return SaleRemovalReason::OutOfStockDiscontinued;
        }

        return $stockLimit !== null && $view->stockLevel->availableStock <= $stockLimit
            ? SaleRemovalReason::SaleUnitsSold
            : null;
    }

    /**
     * The sale's last day at midnight in the business time zone: null when no end date is set, false when the set value is not a usable date.
     */
    private static function lastSaleDay(ProductView $view, ?SaleSettings $settings): DateTimeImmutable|false|null
    {
        $timezone = new DateTimeZone(self::BUSINESS_TIMEZONE);
        $date = $settings !== null ? self::savedEndDate($settings, $timezone) : self::copiedEndDate($view, $timezone);

        if ($date instanceof DateTimeImmutable) {
            return SaleSettings::isTruncatedDate($date) ? false : $date->setTime(0, 0);
        }

        return $date;
    }

    private static function savedEndDate(SaleSettings $settings, DateTimeZone $timezone): DateTimeImmutable|false|null
    {
        return $settings->saleEndDate === null ? null : self::parseFullDate($settings->saleEndDate->format('Y-m-d'), $timezone);
    }

    private static function copiedEndDate(ProductView $view, DateTimeZone $timezone): DateTimeImmutable|false|null
    {
        $field = $view->getCustomField(SaleCustomField::DateEnd->value);

        if ($field === null || ($field instanceof StringCustomFieldValue && $field->value === '')) {
            return null;
        }

        return match (true) {
            $field instanceof DateTimeCustomFieldValue => $field->value->setTimezone($timezone),
            $field instanceof StringCustomFieldValue => self::parseFullDate($field->value, $timezone),
            default => false,
        };
    }

    private static function parseFullDate(string $value, DateTimeZone $timezone): DateTimeImmutable|false
    {
        if (\preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! \checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return false;
        }

        return new DateTimeImmutable('today', $timezone)->setDate((int) $parts[1], (int) $parts[2], (int) $parts[3]);
    }

    private static function copiedStockLimit(ProductView $view): ?int
    {
        $field = $view->getCustomField(SaleCustomField::EndsStock->value);

        return $field instanceof StringCustomFieldValue && \is_numeric($field->value) ? (int) $field->value : null;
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
    private function removeSale(array $skus, SaleRemovalReason $reason): PriceUpdateResult
    {
        $commands = \array_map(
            static fn(Sku $sku): UpdatePriceCommand => new UpdatePriceCommand(
                sku: $sku,
                salePrice: Money::inclusive(0),
            ),
            $skus,
        );

        return $this->updatePricesUseCase->execute(
            skuUpdates: $commands,
            saleSettings: SaleSettings::forRemoval($reason),
        );
    }
}
