<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Inventory\Commands\GenerateVariantSkusCommand;
use App\Application\Inventory\DTOs\VariationProcessingContextDTO;
use App\Application\Inventory\Results\GenerateVariantSkusResult;
use App\Application\Inventory\Services\GenerateStockItemFromVariationService;
use App\Application\Inventory\Services\StockItemParamsBuilderService;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Exceptions\Inventory\InvalidTemplateException;
use App\Domain\Inventory\Events\VariantSkusGeneratedEvent;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\ValueObjects\IntId;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

final readonly class GenerateVariantSkusUseCase
{
    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private ProductSyncService $productSyncService,
        private GenerateStockItemFromVariationService $stockItemGenerator,
        private StockItemParamsBuilderService $paramsBuilder,
        private ProductRepositoryInterface $productRepository,
        private LoggerInterface $logger,
        private int $standardSignProductId,
        private Dispatcher $eventDispatcher,
    ) {}

    /**
     * @throws ResourceNotAvailableException
     * @throws ResourceNotFoundException
     * @throws RecordNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws LockAcquisitionException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws InvalidTemplateException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws InvalidSkuException
     */
    public function execute(GenerateVariantSkusCommand $command): GenerateVariantSkusResult
    {
        $this->logger->info('Starting variant SKU generation', [
            'product_id' => $command->productId->value,
            'template_sku' => $command->templateSku->value,
            'copy_parent_mpn' => $command->copyParentMpn,
            'no_supplier' => $command->noSupplier,
            'is_standard_sign' => $command->isStandardSign,
        ]);

        $product = $this->productSyncService->refreshById($command->productId->value);

        if ($product->variations === null || $product->variations === []) {
            $this->logger->info('Product has no variations', ['product_id' => $command->productId->value]);

            return GenerateVariantSkusResult::noVariations($product->title);
        }

        $template = $this->inventoryClient->getStockItemFull($command->templateSku);
        $this->validateTemplate($template);

        $skuLessVariations = self::filterSkuLessVariations($product->variations);

        if ($skuLessVariations === []) {
            $this->logger->info('All variations already have SKUs', [
                'product_id' => $command->productId->value,
                'total_variations' => \count($product->variations),
            ]);

            return GenerateVariantSkusResult::allSkipped(\count($product->variations), $product->title);
        }

        $standardSignVariations = $command->isStandardSign
            ? $this->loadStandardSignVariations()
            : null;

        $created = 0;
        $failed = 0;
        /** @var list<string> $createdVariants */
        $createdVariants = [];
        /** @var list<int> $failedVariationIds */
        $failedVariationIds = [];

        $context = new VariationProcessingContextDTO($product, $template, $command, $standardSignVariations);

        foreach ($skuLessVariations as $variation) {
            $result = $this->processVariation($variation, $context);

            if ($result !== null) {
                $created++;
                $optionValues = $variation->optionValuesString();
                $createdVariants[] = $optionValues !== ''
                    ? "{$result->value} - {$optionValues}"
                    : $result->value;
            } else {
                $failed++;
                $failedVariationIds[] = $variation->id;
            }
        }

        $this->productSyncService->refreshById($command->productId->value);

        $this->logger->info('Variant SKU generation completed', [
            'product_id' => $command->productId->value,
            'total' => \count($product->variations),
            'skipped' => \count($product->variations) - \count($skuLessVariations),
            'created' => $created,
            'failed' => $failed,
        ]);

        $result = new GenerateVariantSkusResult(
            total: \count($product->variations),
            skipped: \count($product->variations) - \count($skuLessVariations),
            created: $created,
            failed: $failed,
            productTitle: $product->title,
            createdVariants: $createdVariants,
            failedVariationIds: $failedVariationIds,
        );

        $this->dispatchNotificationEvent($result, $command);

        return $result;
    }

    /**
     * @throws InvalidTemplateException
     */
    private function validateTemplate(StockItemFull $template): void
    {
        if ($template->getDefaultSupplier() === null) {
            throw InvalidTemplateException::noDefaultSupplier($template->sku);
        }
    }

    /**
     * @param list<ProductVariation> $variations
     *
     * @return list<ProductVariation>
     */
    private static function filterSkuLessVariations(array $variations): array
    {
        return \array_values(\array_filter(
            $variations,
            static fn(ProductVariation $v): bool => $v->sku === null,
        ));
    }

    /**
     * @return list<ProductVariation>
     *
     * @throws RecordNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    private function loadStandardSignVariations(): array
    {
        $standardProduct = $this->productRepository->getProduct(IntId::from($this->standardSignProductId));

        $this->logger->info('Loaded standard sign product for price matching', [
            'product_id' => $standardProduct->id,
            'variation_count' => \count($standardProduct->variations ?? []),
        ]);

        return $standardProduct->variations ?? [];
    }

    private function dispatchNotificationEvent(GenerateVariantSkusResult $result, GenerateVariantSkusCommand $command): void
    {
        if ($result->created > 0) {
            $this->eventDispatcher->dispatch(new VariantSkusGeneratedEvent(
                productId: $command->productId->value,
                productTitle: $result->productTitle,
                created: $result->created,
                skipped: $result->skipped,
                failed: $result->failed,
                createdVariants: $result->createdVariants,
            ));
        }
    }

    /**
     * @throws LockAcquisitionException
     * @throws InvalidSkuException
     */
    private function processVariation(ProductVariation $variation, VariationProcessingContextDTO $context): ?Sku
    {
        $this->logger->debug('Processing variation', [
            'variation_id' => $variation->id,
            'options' => $variation->optionValuesString(),
        ]);

        try {
            $params = $this->paramsBuilder->build($variation, $context);
            $sku = $this->stockItemGenerator->generate($params, $variation->id);
            $this->logVariationSuccess($variation, $sku);

            return $sku;
        } catch (AbstractApiException $e) {
            $this->logVariationFailure($variation, $e);

            return null;
        }
    }

    private function logVariationSuccess(ProductVariation $variation, Sku $sku): void
    {
        $this->logger->info('Variation processed successfully', [
            'variation_id' => $variation->id,
            'sku' => $sku->value,
        ]);
    }

    private function logVariationFailure(ProductVariation $variation, AbstractApiException $error): void
    {
        $this->logger->error('Failed to process variation', [
            'variation_id' => $variation->id,
            'error' => $error->getMessage(),
        ]);
    }
}
