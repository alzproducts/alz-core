<?php

declare(strict_types=1);

namespace App\Application\Inventory\Services;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Inventory\DTOs\SkuRenameDTO;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class SkuRenameRecoveryService
{
    private const string UNCONFIRMED_SKU = 'not confirmed';

    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private InventoryUpdateClientInterface $inventoryUpdateClient,
        private ProductClientInterface $productClient,
        private SkuChangeRepositoryInterface $auditRepository,
        private Dispatcher $eventDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * Alerts managers when the answer is Unconfirmed; the caller stores the status.
     *
     * @return SkuChangeStatus LinnworksRenamed, Failed (the old SKU is still there) or Unconfirmed
     */
    public function checkUnclearLinnworksRename(SkuRenameDTO $rename): SkuChangeStatus
    {
        $liveSku = $this->readLinnworksSku($rename);

        if ($liveSku === $rename->newSku->value) {
            return SkuChangeStatus::LinnworksRenamed;
        }

        if ($liveSku === $rename->oldSku->value) {
            return SkuChangeStatus::Failed;
        }

        $this->alertManager(
            $rename,
            problem: 'Linnworks could not be confirmed as holding the old or new SKU, and ShopWired was not changed',
            linnworksSku: $liveSku,
            shopwiredSku: $rename->oldSku->value,
        );

        return SkuChangeStatus::Unconfirmed;
    }

    private function readLinnworksSku(SkuRenameDTO $rename): string
    {
        try {
            return $this->inventoryClient->getStockItemFull($rename->stockItemId, retry: false)->sku;
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $readError) {
            $this->logger->warning('Linnworks SKU could not be read back', [
                'sku_change_id' => $rename->changeId,
                'error' => $readError->getMessage(),
            ]);

            return self::UNCONFIRMED_SKU;
        }
    }

    /**
     * @return SkuChangeStatus the final status stored for the change
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recover(SkuRenameDTO $rename, Throwable $shopwiredError): SkuChangeStatus
    {
        $this->logger->warning('ShopWired SKU update failed', [
            'old_sku' => $rename->oldSku->value,
            'new_sku' => $rename->newSku->value,
            'error' => $shopwiredError->getMessage(),
        ]);

        return $shopwiredError instanceof ExternalServiceUnavailableException
            ? $this->recoverFromUnclearAnswer($rename, $shopwiredError)
            : $this->undo($rename, $shopwiredError);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function recoverFromUnclearAnswer(SkuRenameDTO $rename, Throwable $shopwiredError): SkuChangeStatus
    {
        try {
            $liveSku = $this->readLiveSku($rename);
        } catch (InvalidApiRequestException|AuthenticationExpiredException|ResourceNotAvailableException|ExternalServiceUnavailableException|InvalidApiResponseException $readError) {
            return $this->reportUnconfirmed($rename, "{$shopwiredError->getMessage()}; read failed: {$readError->getMessage()}", self::UNCONFIRMED_SKU);
        }

        return match ($liveSku) {
            $rename->newSku->value => $this->settle($rename, SkuChangeStatus::Completed),
            $rename->oldSku->value => $this->undo($rename, $shopwiredError),
            default => $this->reportUnconfirmed($rename, $shopwiredError->getMessage(), $liveSku ?? self::UNCONFIRMED_SKU),
        };
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function readLiveSku(SkuRenameDTO $rename): ?string
    {
        $target = $rename->product;
        $live = $this->productClient->getProductById(
            $target instanceof ProductVariation ? $target->productExternalId : $target->id,
            retry: false,
        );

        return $target instanceof ProductVariation ? self::variationSku($live, $target->id) : $live->sku;
    }

    private static function variationSku(Product $product, int $variationId): ?string
    {
        return \array_find(
            $product->variations ?? [],
            static fn(ProductVariation $variation): bool => $variation->id === $variationId,
        )?->sku;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function undo(SkuRenameDTO $rename, Throwable $shopwiredError): SkuChangeStatus
    {
        try {
            $this->inventoryUpdateClient->updateSku($rename->stockItemId, $rename->oldSku, retry: false);
        } catch (ExternalServiceUnavailableException $undoError) {
            $liveSku = $this->readLinnworksSku($rename);

            if ($liveSku !== $rename->oldSku->value) {
                return $this->reportUndoFailed($rename, $shopwiredError, $undoError, $liveSku);
            }
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException $undoError) {
            return $this->reportUndoFailed($rename, $shopwiredError, $undoError, $rename->newSku->value);
        }

        return $this->settle($rename, SkuChangeStatus::Undone, "ShopWired failed: {$shopwiredError->getMessage()}");
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function reportUndoFailed(SkuRenameDTO $rename, Throwable $shopwiredError, Throwable $undoError, string $linnworksSku): SkuChangeStatus
    {
        // intentional: alert before settling, so a failed step leaves the change for the stuck-change check to report
        $this->alertManager(
            $rename,
            problem: 'ShopWired did not take the new SKU, and putting Linnworks back to the old one was not confirmed',
            linnworksSku: $linnworksSku,
            shopwiredSku: $rename->oldSku->value,
        );

        return $this->settle(
            $rename,
            SkuChangeStatus::UndoFailed,
            "ShopWired failed: {$shopwiredError->getMessage()}; undo failed: {$undoError->getMessage()}",
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function reportUnconfirmed(SkuRenameDTO $rename, string $error, string $shopwiredSku): SkuChangeStatus
    {
        // intentional: alert before settling, so a failed step leaves the change for the stuck-change check to report
        $this->alertManager(
            $rename,
            problem: 'Linnworks took the new SKU, but ShopWired could not be confirmed as holding the old or new one',
            linnworksSku: $rename->newSku->value,
            shopwiredSku: $shopwiredSku,
        );

        return $this->settle($rename, SkuChangeStatus::Unconfirmed, "ShopWired unconfirmed: {$error}");
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function settle(SkuRenameDTO $rename, SkuChangeStatus $status, ?string $errorMessage = null): SkuChangeStatus
    {
        $this->auditRepository->transition($rename->changeId, SkuChangeStatus::LinnworksRenamed, $status, $errorMessage);

        $this->logger->info('SKU rename settled after a ShopWired failure', [
            'sku_change_id' => $rename->changeId,
            'status' => $status->value,
        ]);

        return $status;
    }

    private function alertManager(SkuRenameDTO $rename, string $problem, string $linnworksSku, string $shopwiredSku): void
    {
        $this->eventDispatcher->dispatch(new ManagerAlertEvent(
            title: 'SKU Rename Needs Checking',
            message: \sprintf(
                'Renaming %s to %s: %s. Set the same SKU in both by hand.',
                $rename->oldSku->value,
                $rename->newSku->value,
                $problem,
            ),
            firedAt: new DateTimeImmutable(),
            context: [
                'linnworks_sku' => $linnworksSku,
                'shopwired_sku' => $shopwiredSku,
                'sku_change_id' => $rename->changeId,
            ],
        ));
    }
}
