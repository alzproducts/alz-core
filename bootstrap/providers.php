<?php

declare(strict_types=1);

use App\Providers\AdSpendServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\AuthServiceProvider;
use App\Providers\BingAdsServiceProvider;
use App\Providers\CacheServiceProvider;
use App\Providers\CallTrackingServiceProvider;
use App\Providers\CatalogServiceProvider;
use App\Providers\CheckoutServiceProvider;
use App\Providers\ClickUpServiceProvider;
use App\Providers\ContactSubmissionServiceProvider;
use App\Providers\ConversionServiceProvider;
use App\Providers\DatabaseServiceProvider;
use App\Providers\EventServiceProvider;
use App\Providers\GoogleAdsServiceProvider;
use App\Providers\HelpScoutServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\InventoryServiceProvider;
use App\Providers\LinnworksServiceProvider;
use App\Providers\MixpanelServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\OrderRefundServiceProvider;
use App\Providers\ProductImageServiceProvider;
use App\Providers\ProductSearchFeedServiceProvider;
use App\Providers\QueueObservabilityServiceProvider;
use App\Providers\QuickBooksServiceProvider;
use App\Providers\RateLimitServiceProvider;
use App\Providers\ReviewsIoServiceProvider;
use App\Providers\Schedule\AdsScheduleServiceProvider;
use App\Providers\Schedule\CallTrackingScheduleServiceProvider;
use App\Providers\Schedule\CatalogScheduleServiceProvider;
use App\Providers\Schedule\ContactFormScheduleServiceProvider;
use App\Providers\Schedule\FeedsScheduleServiceProvider;
use App\Providers\Schedule\InventoryScheduleServiceProvider;
use App\Providers\Schedule\LinnworksScheduleServiceProvider;
use App\Providers\Schedule\MixpanelScheduleServiceProvider;
use App\Providers\Schedule\OrderRefundScheduleServiceProvider;
use App\Providers\Schedule\PopularitySnapshotScheduleServiceProvider;
use App\Providers\Schedule\ProductImageScheduleServiceProvider;
use App\Providers\Schedule\QueueMaintenanceScheduleServiceProvider;
use App\Providers\Schedule\QuickBooksScheduleServiceProvider;
use App\Providers\Schedule\ReviewsIoScheduleServiceProvider;
use App\Providers\Schedule\ShopwiredDefinitionScheduleServiceProvider;
use App\Providers\Schedule\ShopwiredScheduleServiceProvider;
use App\Providers\ShopwiredServiceProvider;
use App\Providers\StorageServiceProvider;
use App\Providers\TelescopeServiceProvider;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

return [
    AdSpendServiceProvider::class,
    AppServiceProvider::class,
    AuthServiceProvider::class,
    BingAdsServiceProvider::class,
    CacheServiceProvider::class,
    CallTrackingServiceProvider::class,
    ClickUpServiceProvider::class,
    CatalogServiceProvider::class,
    CheckoutServiceProvider::class,
    ContactSubmissionServiceProvider::class,
    ConversionServiceProvider::class,
    GoogleAdsServiceProvider::class,
    HelpScoutServiceProvider::class,
    LinnworksServiceProvider::class,
    MixpanelServiceProvider::class,
    NotificationServiceProvider::class,
    OrderRefundServiceProvider::class,
    QueueObservabilityServiceProvider::class,
    ProductImageServiceProvider::class,
    ProductSearchFeedServiceProvider::class,
    QuickBooksServiceProvider::class,
    RateLimitServiceProvider::class,
    ReviewsIoServiceProvider::class,
    ShopwiredServiceProvider::class,
    StorageServiceProvider::class,
    DatabaseServiceProvider::class,
    EventServiceProvider::class,
    HorizonServiceProvider::class,
    InventoryServiceProvider::class,

    AdsScheduleServiceProvider::class,
    CallTrackingScheduleServiceProvider::class,
    CatalogScheduleServiceProvider::class,
    ContactFormScheduleServiceProvider::class,
    FeedsScheduleServiceProvider::class,
    LinnworksScheduleServiceProvider::class,
    MixpanelScheduleServiceProvider::class,
    OrderRefundScheduleServiceProvider::class,
    PopularitySnapshotScheduleServiceProvider::class,
    ProductImageScheduleServiceProvider::class,
    QueueMaintenanceScheduleServiceProvider::class,
    QuickBooksScheduleServiceProvider::class,
    ReviewsIoScheduleServiceProvider::class,
    InventoryScheduleServiceProvider::class,
    ShopwiredDefinitionScheduleServiceProvider::class,
    ShopwiredScheduleServiceProvider::class,

    // intentional: the runtime image installs --no-dev, so Telescope's parent class is absent there.
    ...app()->environment('local') && class_exists(TelescopeApplicationServiceProvider::class) ? [TelescopeServiceProvider::class] : [],
];
