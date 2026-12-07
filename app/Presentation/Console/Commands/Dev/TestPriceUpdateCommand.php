<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands\Dev;

use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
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
use Illuminate\Console\Command;

final class TestPriceUpdateCommand extends Command
{
    protected $signature = 'dev:test-price-update
        {sale-price : Sale price to set (e.g. 7.99)}
        {--reason=Dev test sale : Sale reason string}
        {--end-date= : Optional sale end date (Y-m-d)}';

    protected $description = 'Set a sale price on the test product to trigger the full pricing event chain';

    /**
     * @throws MissingRequiredDataException
     */
    public function handle(UpdateProductSellingPricesUseCase $useCase): int
    {
        $salePrice = (float) $this->argument('sale-price');
        if ($salePrice <= 0) {
            $this->error('Sale price must be greater than 0.');
            return self::FAILURE;
        }

        try {
            $saleSettings = $this->buildSaleSettings();
        } catch (DateMalformedStringException) {
            $this->error('Invalid date format: ' . $this->endDateForDisplay() . ' (expected Y-m-d)');
            return self::FAILURE;
        }

        /** @var string $sku */
        $sku = \config('shopwired.test_product.sku');
        $this->info("Updating SKU {$sku} → sale price £{$salePrice}");

        return $this->executePriceUpdate($useCase, Sku::fromTrusted($sku), $salePrice, $saleSettings);
    }

    private function endDateForDisplay(): string
    {
        $endDate = $this->option('end-date');

        return \is_string($endDate) ? $endDate : '(null)';
    }

    /**
     * @throws DateMalformedStringException
     */
    private function buildSaleSettings(): SaleSettings
    {
        /** @var string $reason */
        $reason = $this->option('reason');
        /** @var string|null $endDateStr */
        $endDateStr = $this->option('end-date');

        return new SaleSettings(
            saleReason: $reason,
            saleStartDate: new DateTimeImmutable(),
            saleEndDate: $endDateStr !== null ? new DateTimeImmutable($endDateStr) : null,
        );
    }

    /**
     * @throws MissingRequiredDataException
     */
    private function executePriceUpdate(UpdateProductSellingPricesUseCase $useCase, Sku $sku, float $salePrice, SaleSettings $saleSettings): int
    {
        try {
            $result = $useCase->execute(
                skuUpdates: [new UpdatePriceCommand(sku: $sku, salePrice: Money::inclusive($salePrice))],
                saleSettings: $saleSettings,
            );

            return $this->displayPriceUpdateResult($result);
        } catch (ValidationFailedException $e) {
            $this->error("Failed: {$e->reason}");

            return self::FAILURE;
        } catch (InvalidApiResponseException|ExternalServiceUnavailableException|DatabaseOperationFailedException|DuplicateRecordException|RecordNotFoundException|ResourceNotFoundException|InvalidCustomFieldValueException $e) {
            $this->error("Failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }

    private function displayPriceUpdateResult(PriceUpdateResult $result): int
    {
        $this->info("Done — {$result->succeeded} succeeded, " . \count($result->skipped) . ' skipped');

        foreach ($result->skipped as $skip) {
            $this->warn("  Skipped {$skip->sku->value}: {$skip->reason}");
        }

        foreach ($result->permanentFailures as $failure) {
            $this->error("  Failed: {$failure->error}");
        }

        return $result->permanentFailures !== [] ? self::FAILURE : self::SUCCESS;
    }
}
