<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Inventory\Enums\LockName;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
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

final readonly class UpdateSkuUseCase
{
    private const int LOCK_TIMEOUT_SECONDS = 30;

    /**
     * Worst case 140 s: UpdateSkuJob, the only caller, is killed at its 110 s timeout, which a blocking 30 s Linnworks
     * attempt can overrun before the signal is handled. The 3 Linnworks calls alone could take 276 s (3 x 92 s), so the job
     * timeout is the bound: raise this with it. Plus a 10 s margin.
     */
    private const int LOCK_HOLD_SECONDS = 150;

    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private InventoryUpdateClientInterface $inventoryUpdateClient,
        private BasicProductUpdateClientInterface $shopwiredClient,
        private SkuChangeRepositoryInterface $auditRepository,
        private LockManagerInterface $lockManager,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws InvalidSkuException
     * @throws SkuGenerationFailedException
     * @throws LockAcquisitionException
     * @throws SkuUpdateFailedException
     * @throws ResourceNotFoundException
     * @throws ResourceNotAvailableException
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
        $this->logger->info('Updating SKU', [
            'old_sku' => $command->oldSku,
            'type' => $command->type->value,
            'reason' => $command->reason->value,
        ]);

        $oldSkuValue = Sku::fromTrusted($command->oldSku);

        [$newSku, $auditId] = $this->lockManager->withLock(
            LockName::SkuGeneration->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            function () use ($command, $oldSkuValue): array {
                $newSku = $this->resolveNewSku($command);

                $this->logger->info('Starting SKU update', [
                    'old_sku' => $command->oldSku,
                    'new_sku' => $newSku->value,
                    'type' => $command->type->value,
                    'reason' => $command->reason->value,
                ]);

                $auditId = $this->auditRepository->create(
                    oldSku: $command->oldSku,
                    newSku: $newSku,
                    reason: $command->reason,
                );

                $this->updateLinnworksSku($command, $oldSkuValue, $newSku, $auditId);

                return [$newSku, $auditId];
            },
        );

        try {
            $this->shopwiredClient->update(new UpdateBasicProductCommand(
                identifier: $oldSkuValue,
                newSku: $newSku,
            ));
        } catch (ResourceNotFoundException|RecordNotFoundException|ResourceNotAvailableException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            $this->compensateAndRethrow($auditId, $command->oldSku, $newSku, $e);
        }

        $this->auditRepository->markComplete($auditId);

        $this->logger->info('SKU update completed successfully', [
            'old_sku' => $command->oldSku,
            'new_sku' => $newSku->value,
        ]);
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function updateLinnworksSku(UpdateSkuCommand $command, Sku $oldSkuValue, Sku $newSku, string $auditId): void
    {
        try {
            $this->inventoryUpdateClient->updateSku($oldSkuValue, $newSku);
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            $this->logger->error('Linnworks SKU update failed', [
                'old_sku' => $command->oldSku,
                'new_sku' => $newSku->value,
                'error' => $e->getMessage(),
            ]);
            $this->auditRepository->recordError($auditId, "Linnworks failed: {$e->getMessage()}");

            throw $e;
        }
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

    /**
     * @throws SkuUpdateFailedException
     * @throws ResourceNotFoundException
     * @throws RecordNotFoundException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function compensateAndRethrow(
        string $auditId,
        string $oldSku,
        Sku $newSku,
        ResourceNotFoundException|RecordNotFoundException|ResourceNotAvailableException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $originalError,
    ): never {
        $this->logger->warning('ShopWired update failed, attempting Linnworks compensation', [
            'old_sku' => $oldSku,
            'new_sku' => $newSku->value,
            'error' => $originalError->getMessage(),
        ]);

        $oldSkuValue = Sku::fromTrusted($oldSku);

        try {
            $this->inventoryUpdateClient->updateSku($newSku, $oldSkuValue);

            $this->logger->info('Linnworks compensation successful', [
                'reverted_to' => $oldSku,
            ]);

            $this->auditRepository->recordError(
                $auditId,
                "ShopWired failed (compensated): {$originalError->getMessage()}",
            );

            throw $originalError;
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $compensationError) {
            $this->logger->critical('COMPENSATION FAILED - manual intervention required', [
                'linnworks_has' => $newSku->value,
                'shopwired_has' => $oldSku,
                'original_error' => $originalError->getMessage(),
                'compensation_error' => $compensationError->getMessage(),
            ]);

            $this->auditRepository->recordError(
                $auditId,
                "ShopWired failed + compensation failed: {$compensationError->getMessage()}",
            );

            throw new SkuUpdateFailedException(
                oldSku: $oldSku,
                newSku: $newSku->value,
                failedSystem: 'shopwired+compensation',
                reason: "Original: {$originalError->getMessage()}, Compensation: {$compensationError->getMessage()}",
                previous: $compensationError,
            );
        }
    }
}
