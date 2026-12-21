<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\Results\SaleDateRepairResult;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

/**
 * Restores on-sale products' truncated sale date fields (a `Y-m-d` date ShopWired kept as its year) from the product's sale settings row.
 * Writes only the date fields: it never takes a product off sale.
 */
final readonly class RepairTruncatedSaleDatesUseCase
{
    private const array DATE_FIELDS = [SaleCustomField::DateStart, SaleCustomField::DateEnd];

    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private SaleSettingsRepositoryInterface $saleSettingsRepository,
        private ProductUpdateClientInterface $productUpdateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<SaleDateRepairResult> the repairs made, or in a dry run the repairs it would make
     *
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiResponseException
     */
    public function execute(bool $dryRun): array
    {
        $this->logger->info('Repairing truncated sale dates', ['dry_run' => $dryRun]);

        $repairs = [];

        foreach ($this->productRepository->findProductViewsOnSale() as $view) {
            $productRepairs = $this->repairsFor($view);
            if ($productRepairs === []) {
                continue;
            }

            if (! $dryRun) {
                $this->write($productRepairs);
            }

            \array_push($repairs, ...$productRepairs);
        }

        return $repairs;
    }

    /**
     * @return list<SaleDateRepairResult>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function repairsFor(ProductView $view): array
    {
        $truncatedFields = \array_values(\array_filter(
            self::DATE_FIELDS,
            static fn(SaleCustomField $field): bool => self::isTruncated($view, $field),
        ));
        if ($truncatedFields === []) {
            return [];
        }

        $settings = $this->saleSettingsRepository->findByProduct($view->id);

        return \array_values(\array_filter(\array_map(
            fn(SaleCustomField $field): ?SaleDateRepairResult => $this->repairFromSettings($view, $field, $settings),
            $truncatedFields,
        )));
    }

    private function repairFromSettings(ProductView $view, SaleCustomField $field, ?SaleSettings $settings): ?SaleDateRepairResult
    {
        $date = $field === SaleCustomField::DateStart ? $settings?->saleStartDate : $settings?->saleEndDate;

        if ($date === null) {
            $this->logger->warning('Cannot repair truncated sale date: no date in the sale settings row', [
                'product_id' => $view->id->value,
                'field' => $field->value,
            ]);

            return null;
        }

        return new SaleDateRepairResult($view->id, $field, $date);
    }

    private static function isTruncated(ProductView $view, SaleCustomField $field): bool
    {
        $value = $view->getCustomField($field->value);

        return $value instanceof DateTimeCustomFieldValue && SaleSettings::isTruncatedDate($value->value);
    }

    /**
     * @param non-empty-list<SaleDateRepairResult> $repairs
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function write(array $repairs): void
    {
        $fields = [];
        foreach ($repairs as $repair) {
            $fields[$repair->field->value] = SaleSettings::toShopwiredDate($repair->restoredDate);
        }

        $productId = $repairs[0]->productId;
        $this->productUpdateClient->updateCustomFields($productId->value, $fields);

        $this->logger->info('Repaired truncated sale dates', [
            'product_id' => $productId->value,
            'fields' => \array_map(
                static fn(SaleDateRepairResult $r): string => $r->field->value . '=' . $r->restoredDate->format('Y-m-d'),
                $repairs,
            ),
        ]);
    }
}
