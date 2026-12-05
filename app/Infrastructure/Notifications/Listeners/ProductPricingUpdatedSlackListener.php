<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Listeners;

use App\Application\Contracts\ChatNotificationInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Notifications\DTOs\PriceUpdateAlertDataDTO;
use App\Domain\Catalog\Product\Events\ProductPricingUpdatedEvent;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\InvalidConfigurationException;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProductPricingUpdatedSlackListener implements ShouldQueue
{
    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        private readonly ChatNotificationInterface $chat,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly SaleSettingsRepositoryInterface $saleSettingsRepo,
    ) {}

    /**
     * @throws InvalidConfigurationException When Slack channel is not configured
     * @throws ExternalServiceUnavailableException On Slack delivery failure
     * @throws DatabaseOperationFailedException On sale settings DB query failure
     * @throws DuplicateRecordException On sale settings DB constraint violation
     */
    public function handle(ProductPricingUpdatedEvent $event): void
    {
        $productContext = $this->enrichProductContext($event);

        $this->chat->sendPriceUpdateAlert(new PriceUpdateAlertDataDTO(
            productId: $event->productId,
            priceChanges: $event->priceChanges,
            productTitle: $productContext->title,
            productUrl: $productContext->publicUrl,
            saleSettings: $this->resolveSaleSettings($event),
            saleSubmissionContext: $event->saleSubmissionContext,
        ));
    }

    private function enrichProductContext(ProductPricingUpdatedEvent $event): PricingAlertProductContext
    {
        try {
            return PricingAlertProductContext::fromView($this->productRepository->findDetailedProductView($event->productId));
        } catch (Exception $e) {
            Log::warning('Could not enrich pricing notification with product details', [
                'product_id' => $event->productId->value,
                'exception' => $e->getMessage(),
            ]);

            return PricingAlertProductContext::unavailable();
        }
    }

    /**
     * @throws DatabaseOperationFailedException On query failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database unavailable
     */
    private function resolveSaleSettings(ProductPricingUpdatedEvent $event): ?SaleSettings
    {
        return $event->saleSubmissionContext === null
            ? $this->saleSettingsRepo->findByProduct($event->productId)
            : null;
    }

    public function failed(ProductPricingUpdatedEvent $event, Throwable $e): void
    {
        Log::error('Could not send product pricing update notification', [
            'product_id' => $event->productId->value,
            'exception' => $e->getMessage(),
        ]);
    }
}
