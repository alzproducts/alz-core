<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Inventory\DTOs\SkuRenameDTO;
use App\Application\Inventory\Enums\LockName;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Application\Inventory\Services\SkuRenameRecoveryService;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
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
use App\Domain\Exceptions\Inventory\SkuGenerationFailedException;
use App\Domain\Exceptions\Inventory\SkuUpdateFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateType;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class UpdateSkuUseCase
{
    private const int LOCK_TIMEOUT_SECONDS = 30;

    /**
     * Worst case 140 s: UpdateSkuJob, the only caller, is killed at its 110 s timeout, which a blocking 30 s Linnworks
     * attempt can overrun before the signal is handled. The Linnworks calls alone could take 182 s (92 s to generate a
     * SKU, then 3 x 30 s), so the job timeout is the bound: raise this with it. Plus a 10 s margin.
     */
    private const int LOCK_HOLD_SECONDS = 150;

    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private InventoryUpdateClientInterface $inventoryUpdateClient,
        private BasicProductUpdateClientInterface $shopwiredClient,
        private ProductRepositoryInterface $productRepository,
        private SkuChangeRepositoryInterface $auditRepository,
        private SkuRenameRecoveryService $recovery,
        private LockManagerInterface $lockManager,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws InvalidSkuException
     * @throws SkuGenerationFailedException
     * @throws LockAcquisitionException
     * @throws SkuUpdateFailedException
     * @throws ResourceNotFoundException
     * @throws RecordNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function execute(UpdateSkuCommand $command): void
    {
        $this->logger->info('Updating SKU', ['old_sku' => $command->oldSku, 'type' => $command->type->value]);

        $product = $this->productRepository->getBasicProduct(Sku::fromTrusted($command->oldSku));

        $rename = $this->lockManager->withLock(
            LockName::SkuGeneration->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            fn(): SkuRenameDTO => $this->renameInLinnworks($command, $product),
        );

        $this->finishInShopwired($rename);

        $this->logger->info('SKU update completed successfully', [
            'old_sku' => $command->oldSku,
            'new_sku' => $rename->newSku->value,
        ]);
    }

    /**
     * @throws InvalidSkuException
     * @throws SkuGenerationFailedException
     * @throws SkuUpdateFailedException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function renameInLinnworks(UpdateSkuCommand $command, Product|ProductVariation $product): SkuRenameDTO
    {
        $newSku = $this->resolveNewSku($command);
        $changeId = $this->startChange($command, $newSku);

        try {
            // intentional: UpdateSkuJob's 110 s must also cover the read-back, so these calls get one attempt each
            $stockItemId = $this->inventoryClient->resolveStockItemId(Sku::fromTrusted($command->oldSku), retry: false);
            $rename = new SkuRenameDTO($changeId, Sku::fromTrusted($command->oldSku), $newSku, $stockItemId, $product);
            $this->updateLinnworksSku($rename);
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            $this->storeLinnworksFailure($changeId, $e);

            throw $e;
        }

        return $rename;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function startChange(UpdateSkuCommand $command, Sku $newSku): string
    {
        $changeId = $this->auditRepository->create($command->oldSku, $newSku, $command->reason);

        $this->logger->info('Starting SKU update', [
            'sku_change_id' => $changeId,
            'old_sku' => $command->oldSku,
            'new_sku' => $newSku->value,
            'reason' => $command->reason->value,
        ]);

        return $changeId;
    }

    /**
     * @throws SkuUpdateFailedException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function updateLinnworksSku(SkuRenameDTO $rename): void
    {
        try {
            $this->inventoryUpdateClient->updateSku($rename->stockItemId, $rename->newSku, retry: false);
        } catch (ExternalServiceUnavailableException $e) {
            $status = $this->recovery->checkUnclearLinnworksRename($rename);

            if ($status === SkuChangeStatus::Unconfirmed) {
                throw $this->storeUnconfirmed($rename, $e);
            }

            if ($status !== SkuChangeStatus::LinnworksRenamed) {
                throw $e;
            }
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function storeLinnworksFailure(string $changeId, Throwable $linnworksError): void
    {
        $this->logger->error('Linnworks SKU update failed', [
            'sku_change_id' => $changeId,
            'error' => $linnworksError->getMessage(),
        ]);
        $this->auditRepository->transition(
            $changeId,
            SkuChangeStatus::Started,
            SkuChangeStatus::Failed,
            "Linnworks failed: {$linnworksError->getMessage()}",
        );
    }

    private function storeUnconfirmed(SkuRenameDTO $rename, ExternalServiceUnavailableException $linnworksError): SkuUpdateFailedException
    {
        try {
            $this->auditRepository->transition(
                $rename->changeId,
                SkuChangeStatus::Started,
                SkuChangeStatus::Unconfirmed,
                "Linnworks unconfirmed: {$linnworksError->getMessage()}",
            );
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException $e) {
            // intentional: Linnworks may hold the new SKU, so a storage failure must not let the job retry the rename
            return self::updateFailed($rename, 'audit', 'The status could not be stored', $e);
        }

        return self::updateFailed($rename, 'linnworks', 'Rename ended as unconfirmed', $linnworksError);
    }

    /**
     * @throws SkuUpdateFailedException
     */
    private function finishInShopwired(SkuRenameDTO $rename): void
    {
        try {
            $this->auditRepository->transition($rename->changeId, SkuChangeStatus::Started, SkuChangeStatus::LinnworksRenamed);

            $shopwiredError = $this->renameInShopwired($rename);
            $status = $shopwiredError === null
                ? $this->complete($rename)
                : $this->recovery->recover($rename, $shopwiredError);
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException $e) {
            // intentional: a retry would rename again, so failures after Linnworks took the new SKU change type
            throw self::updateFailed($rename, 'audit', 'The status could not be stored', $e);
        }

        if ($status !== SkuChangeStatus::Completed) {
            throw self::updateFailed($rename, 'shopwired', "Rename ended as {$status->value}", $shopwiredError);
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function complete(SkuRenameDTO $rename): SkuChangeStatus
    {
        $this->auditRepository->transition($rename->changeId, SkuChangeStatus::LinnworksRenamed, SkuChangeStatus::Completed);

        return SkuChangeStatus::Completed;
    }

    private function renameInShopwired(SkuRenameDTO $rename): ?Throwable
    {
        try {
            // intentional: UpdateSkuJob's 110 s must also cover the read-back and the Linnworks undo after a hung rename
            $this->shopwiredClient->update(
                new UpdateBasicProductCommand(identifier: $rename->oldSku, newSku: $rename->newSku),
                urgent: true,
            );

            return null;
        } catch (RecordNotFoundException|ResourceNotAvailableException|InvalidApiRequestException|AuthenticationExpiredException|ExternalServiceUnavailableException|InvalidCustomFieldValueException|DatabaseOperationFailedException|MissingRequiredDataException|DuplicateRecordException $e) {
            return $e;
        }
    }

    private static function updateFailed(SkuRenameDTO $rename, string $failedSystem, string $reason, ?Throwable $previous): SkuUpdateFailedException
    {
        return new SkuUpdateFailedException(
            oldSku: $rename->oldSku->value,
            newSku: $rename->newSku->value,
            failedSystem: $failedSystem,
            reason: $reason,
            previous: $previous,
        );
    }

    /**
     * @throws InvalidSkuException
     * @throws SkuGenerationFailedException
     * @throws InvalidApiRequestException
     * @throws ResourceNotFoundException
     */
    private function resolveNewSku(UpdateSkuCommand $command): Sku
    {
        if ($command->type === SkuUpdateType::Provided) {
            return $command->getProvidedSku();
        }

        try {
            return $this->inventoryClient->getNewItemNumber();
        } catch (AuthenticationExpiredException|ExternalServiceUnavailableException|InvalidApiResponseException $e) {
            throw new SkuGenerationFailedException($e->getMessage(), $e);
        }
    }
}
