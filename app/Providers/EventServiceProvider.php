<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Catalog\Product\Events\MasterCreatedEvent;
use App\Domain\Catalog\Product\Events\ProductPricingUpdatedEvent;
use App\Domain\Catalog\Product\Events\ProductVersionDerivedEvent;
use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Domain\ContactSubmission\Events\ContactFormProcessedEvent;
use App\Domain\ContactSubmission\Events\ContactFormProcessingFailedEvent;
use App\Domain\Inventory\Events\VariantSkusGeneratedEvent;
use App\Domain\Notifications\Events\AdminAlertEvent;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Infrastructure\Catalog\Listeners\UpdateProductImageShopCopyListener;
use App\Infrastructure\Catalog\Listeners\UpdateShopwiredProductImageListener;
use App\Infrastructure\Database\AgentRead\Listeners\RunAgentReadGrantsListener;
use App\Infrastructure\Linnworks\Listeners\UpdateLinnworksSellingPriceEpsListener;
use App\Infrastructure\Notifications\Listeners\AdminAlertSlackListener;
use App\Infrastructure\Notifications\Listeners\ContactFormFailedSlackListener;
use App\Infrastructure\Notifications\Listeners\ContactFormProcessedSlackListener;
use App\Infrastructure\Notifications\Listeners\HorizonLongWaitSlackListener;
use App\Infrastructure\Notifications\Listeners\ManagerAlertSlackListener;
use App\Infrastructure\Notifications\Listeners\ProductPricingUpdatedSlackListener;
use App\Infrastructure\Notifications\Listeners\VariantSkusGeneratedSlackListener;
use App\Infrastructure\Operations\Listeners\RecordPricePeriodListener;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Log\Logger;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Events\LongWaitDetected;
use Laravel\Octane\Events\RequestTerminated;
use Monolog\ResettableInterface;

final class EventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerDomainEventListeners();
        $this->registerAlertListeners();
        $this->registerLogFlushListeners();
        $this->registerMigrationListeners();
    }

    private function registerDomainEventListeners(): void
    {
        Event::listen(SkuRetailPricingUpdatedEvent::class, RecordPricePeriodListener::class);
        Event::listen(SkuRetailPricingUpdatedEvent::class, UpdateLinnworksSellingPriceEpsListener::class);
        Event::listen(ProductPricingUpdatedEvent::class, ProductPricingUpdatedSlackListener::class);
        Event::listen(VariantSkusGeneratedEvent::class, VariantSkusGeneratedSlackListener::class);
        Event::listen(MasterCreatedEvent::class, UpdateProductImageShopCopyListener::class);
        Event::listen(ProductVersionDerivedEvent::class, UpdateShopwiredProductImageListener::class);
        Event::listen(ContactFormProcessedEvent::class, ContactFormProcessedSlackListener::class);
        Event::listen(ContactFormProcessingFailedEvent::class, ContactFormFailedSlackListener::class);
    }

    private function registerAlertListeners(): void
    {
        Event::listen(AdminAlertEvent::class, AdminAlertSlackListener::class);
        Event::listen(ManagerAlertEvent::class, ManagerAlertSlackListener::class);
        Event::listen(LongWaitDetected::class, HorizonLongWaitSlackListener::class);
    }

    private function registerMigrationListeners(): void
    {
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], RunAgentReadGrantsListener::class);
    }

    private function registerLogFlushListeners(): void
    {
        // intentional: returns nothing; false from a Looping listener stops the worker taking jobs.
        Event::listen([RequestTerminated::class, Looping::class, WorkerStopping::class], static function (): void {
            $channel = Log::getChannels()['grafana'] ?? null;
            $monolog = $channel instanceof Logger ? $channel->getLogger() : null;

            if ($monolog instanceof ResettableInterface) {
                $monolog->reset();
            }
        });
    }
}
