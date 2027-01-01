<?php

declare(strict_types=1);

use App\Domain\Access\Enums\RoleTier;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Infrastructure\Sentry\SentryUserContextMiddleware;
use App\Presentation\Http\Api\Controllers\BrandController;
use App\Presentation\Http\Api\Controllers\BrandUpdateController;
use App\Presentation\Http\Api\Controllers\CallTracking\AssignTrackingNumberController;
use App\Presentation\Http\Api\Controllers\CategoryController;
use App\Presentation\Http\Api\Controllers\CategoryUpdateController;
use App\Presentation\Http\Api\Controllers\ClickUp\ClickUpAuthController;
use App\Presentation\Http\Api\Controllers\ClickUp\ClickUpTaskController;
use App\Presentation\Http\Api\Controllers\ContactSubmissionDashboardController;
use App\Presentation\Http\Api\Controllers\Conversion\LeadConversionController;
use App\Presentation\Http\Api\Controllers\Conversion\QuoteConversionController;
use App\Presentation\Http\Api\Controllers\CurrentUserController;
use App\Presentation\Http\Api\Controllers\CustomFieldDefinitionController;
use App\Presentation\Http\Api\Controllers\CustomFieldGeneralSettingsController;
use App\Presentation\Http\Api\Controllers\CustomFieldProductSettingsController;
use App\Presentation\Http\Api\Controllers\FailedRefundController;
use App\Presentation\Http\Api\Controllers\FilterGroupController;
use App\Presentation\Http\Api\Controllers\ImageQualityReportController;
use App\Presentation\Http\Api\Controllers\ListFailedQuickBooksOrdersController;
use App\Presentation\Http\Api\Controllers\ListQuickBooksOrderSyncRunsController;
use App\Presentation\Http\Api\Controllers\OrderStatusSummaryController;
use App\Presentation\Http\Api\Controllers\ProductController;
use App\Presentation\Http\Api\Controllers\ProductImageController;
use App\Presentation\Http\Api\Controllers\ProductInventoryUpdateController;
use App\Presentation\Http\Api\Controllers\ProductPricingUpdateController;
use App\Presentation\Http\Api\Controllers\ProductProfitByProductReportController;
use App\Presentation\Http\Api\Controllers\ProductProfitExceptionsController;
use App\Presentation\Http\Api\Controllers\ProductProfitReportController;
use App\Presentation\Http\Api\Controllers\ProductRefreshController;
use App\Presentation\Http\Api\Controllers\ProductUpdateController;
use App\Presentation\Http\Api\Controllers\QuickBooksMappingController;
use App\Presentation\Http\Api\Controllers\QuickBooksMappingUpdateController;
use App\Presentation\Http\Api\Controllers\RefundController;
use App\Presentation\Http\Api\Controllers\SupplierNamesController;
use App\Presentation\Http\Api\Controllers\SyncQuickBooksOrderRangeController;
use App\Presentation\Http\Api\Controllers\SyncQuickBooksOrdersController;
use App\Presentation\Http\Api\Controllers\VariationController;
use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use App\Presentation\Http\Checkout\Controllers\BasketRecoveryController;
use App\Presentation\Http\Checkout\Controllers\CheckoutSnapshotController;
use App\Presentation\Http\Checkout\Controllers\LostBasketDetailsController;
use App\Presentation\Http\ContactForm\Controllers\ContactFormController;
use App\Presentation\Http\HelpScout\Controllers\ConversationsController;
use App\Presentation\Http\HelpScout\Controllers\ProfileController;
use App\Presentation\Http\HelpScout\Middleware\DetectRefreshMiddleware;
use App\Presentation\Http\HelpScout\Middleware\HandleHelpScoutExceptionsMiddleware;
use App\Presentation\Http\Middleware\AuthenticateServiceCallerMiddleware;
use App\Presentation\Http\Middleware\EnsureCustomFieldsWritableMiddleware;
use App\Presentation\Http\Middleware\EnsureQueuedCustomFieldsWritableMiddleware;
use App\Presentation\Http\Middleware\EnsureRoleTierMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use App\Presentation\Http\Middleware\QueuedCustomFieldWriteEnum;
use App\Presentation\Http\Middleware\RejectHoneypotMiddleware;
use App\Presentation\Http\Middleware\ThrottleServiceCallerMiddleware;
use App\Presentation\Http\Middleware\ThrottleSignedInUserMiddleware;
use App\Presentation\Http\Middleware\VerifyShopwiredWebhookSignatureMiddleware;
use App\Presentation\Http\Middleware\VerifyTwilioWebhookSignatureMiddleware;
use App\Presentation\Http\Shopwired\Passthrough\Controllers\ShopwiredPassthroughController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookBrandController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookCategoryController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookCustomerController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookOrderController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookProductController;
use App\Presentation\Http\Twilio\Webhooks\Controllers\TwilioCallStartedController;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'throttle:public-default',
    RejectHoneypotMiddleware::class,
])->group(static function (): void {
    Route::post('contact', ContactFormController::class);
});

Route::middleware([
    'throttle:public-default',
])->group(static function (): void {
    Route::post('checkout/snapshot', CheckoutSnapshotController::class);
    Route::post('display-number', AssignTrackingNumberController::class);
});

Route::prefix('webhooks/shopwired')
    ->middleware(['throttle:webhooks', VerifyShopwiredWebhookSignatureMiddleware::class])
    ->group(static function (): void {
        Route::post('orders', ShopwiredWebhookOrderController::class);
        Route::post('products', ShopwiredWebhookProductController::class);
        Route::post('customers', ShopwiredWebhookCustomerController::class);
        Route::post('categories', ShopwiredWebhookCategoryController::class);
        Route::post('brands', ShopwiredWebhookBrandController::class);
    });

Route::prefix('webhooks/twilio')
    ->middleware(['throttle:webhooks', VerifyTwilioWebhookSignatureMiddleware::class])
    ->group(static function (): void {
        Route::post('call-started', TwilioCallStartedController::class);
    });

// Service-caller routes throttle twice, like the user routes below: 'global' per IP before the token check,
// then per caller after it, so other traffic from a caller's IP does not spend its budget.
Route::middleware([
    'throttle:global',
    AuthenticateServiceCallerMiddleware::using('alz_connect'),
    ThrottleServiceCallerMiddleware::class,
])->group(static function (): void {
    Route::get('orders/status-summary', OrderStatusSummaryController::class);
    Route::get('orders/{shopwiredOrderId}/lost-basket-details', LostBasketDetailsController::class)
        ->whereNumber('shopwiredOrderId');
});

// intentional: no ThrottleServiceCallerMiddleware, whose 60 a minute is below the ShopWired limiter this route uses.
Route::middleware([
    'throttle:global',
    AuthenticateServiceCallerMiddleware::using('alz_connect'),
])->group(static function (): void {
    Route::match(['get', 'post', 'put', 'delete'], 'shopwired/{path}', ShopwiredPassthroughController::class)
        ->where('path', '.+');
});

Route::prefix('agent')->middleware([
    'throttle:global',
    AuthenticateServiceCallerMiddleware::using('agent_reports'),
    ThrottleServiceCallerMiddleware::class,
])->group(static function (): void {
    Route::get('reports/product-profit', ProductProfitReportController::class);
});

// User routes throttle twice: 'global' per IP before the JWT is verified, so an unauthenticated
// flood never reaches the check; 'api' per signed-in user once it and any approval check pass
// (ThrottleSignedInUserMiddleware).
Route::middleware([
    'throttle:global',
    ValidateSupabaseJwtMiddleware::class,
    SentryUserContextMiddleware::class,
])->group(static function (): void {

    Route::get('user', CurrentUserController::class)->middleware(ThrottleSignedInUserMiddleware::class);

    Route::prefix('helpscout')->middleware([
        HandleHelpScoutExceptionsMiddleware::class,
        EnsureUserApprovedMiddleware::class,
        ThrottleSignedInUserMiddleware::class,
        EnsureRoleTierMiddleware::using(RoleTier::Staff),
    ])->group(static function (): void {
        Route::prefix('conversations')->middleware(DetectRefreshMiddleware::class)->group(static function (): void {
            Route::match(['get', 'post'], 'assigned', [ConversationsController::class, 'assigned']);
            Route::match(['get', 'post'], 'todos', [ConversationsController::class, 'todos']);
            Route::match(['get', 'post'], 'negative-reviews', [ConversationsController::class, 'negativeReviews']);
            Route::match(['get', 'post'], 'escalations', [ConversationsController::class, 'escalations']);
        });

        Route::prefix('user')->group(static function (): void {
            Route::get('profile', ProfileController::class);
        });
    });

});

Route::middleware([
    'throttle:global',
    ValidateSupabaseJwtMiddleware::class,
    EnsureUserApprovedMiddleware::class,
    ThrottleSignedInUserMiddleware::class,
    EnsureRoleTierMiddleware::using(RoleTier::Staff),
    SentryUserContextMiddleware::class,
])
    ->group(static function (): void {
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{productId}', [ProductController::class, 'show'])
            ->whereNumber('productId');
        Route::put('products/{productId}', [ProductUpdateController::class, 'updateFields'])
            ->whereNumber('productId');
        Route::get('products/{productId}/custom-fields', [ProductController::class, 'customFields'])
            ->whereNumber('productId');
        Route::put('products/{productId}/custom-fields', [ProductUpdateController::class, 'updateCustomFields'])
            ->whereNumber('productId')
            ->middleware(EnsureCustomFieldsWritableMiddleware::using(CustomFieldItemType::Product));
        Route::put('products/{productId}/prices', [ProductPricingUpdateController::class, 'updatePrices'])
            ->whereNumber('productId')
            ->middleware(EnsureQueuedCustomFieldsWritableMiddleware::using(QueuedCustomFieldWriteEnum::SaleSettings));
        Route::prefix('products/{productId}/images')->whereNumber('productId')->group(static function (): void {
            Route::get('', [ProductImageController::class, 'index']);
            Route::post('', [ProductImageController::class, 'store']);
            Route::put('{imageId}', [ProductImageController::class, 'update'])->whereUuid('imageId');
            Route::delete('{imageId}', [ProductImageController::class, 'destroy'])->whereUuid('imageId');
        });
        Route::post('products/refresh', [ProductRefreshController::class, 'refreshAll']);
        Route::post('products/{productId}/refresh', [ProductRefreshController::class, 'refresh'])
            ->whereNumber('productId');
        Route::post('products/{productId}/generate-variant-skus', [ProductUpdateController::class, 'generateVariantSkus'])
            ->whereNumber('productId');
        Route::post('products/free-delivery', [ProductUpdateController::class, 'updateFreeDelivery'])
            ->middleware(EnsureQueuedCustomFieldsWritableMiddleware::using(QueuedCustomFieldWriteEnum::FreeDelivery));
        Route::put('products/cost-prices', [ProductPricingUpdateController::class, 'updateCostPrices']);
        Route::put('products/inventory', [ProductInventoryUpdateController::class, 'update']);

        Route::get('reports/image-quality', ImageQualityReportController::class);
        Route::prefix('reports/product-profit')
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminOnly))
            ->group(static function (): void {
                Route::get('/', ProductProfitReportController::class);
                Route::get('products', ProductProfitByProductReportController::class);
                Route::get('exceptions', ProductProfitExceptionsController::class);
            });

        Route::get('products/variations', [VariationController::class, 'index']);

        Route::get('categories', [CategoryController::class, 'index']);
        Route::get('categories/{categoryId}', [CategoryController::class, 'show'])
            ->whereNumber('categoryId');
        Route::put('categories/{categoryId}', [CategoryUpdateController::class, 'updateFields'])
            ->whereNumber('categoryId');
        Route::get('categories/{categoryId}/custom-fields', [CategoryController::class, 'customFields'])
            ->whereNumber('categoryId');
        Route::put('categories/{categoryId}/custom-fields', [CategoryUpdateController::class, 'updateCustomFields'])
            ->whereNumber('categoryId')
            ->middleware(EnsureCustomFieldsWritableMiddleware::using(CustomFieldItemType::Category));
        Route::post('categories/refresh', [CategoryUpdateController::class, 'refreshAll']);
        Route::post('categories/{categoryId}/refresh', [CategoryUpdateController::class, 'refresh'])
            ->whereNumber('categoryId');

        Route::get('brands', [BrandController::class, 'index']);
        Route::get('brands/{brandId}', [BrandController::class, 'show'])
            ->whereNumber('brandId');
        Route::put('brands/{brandId}', [BrandUpdateController::class, 'updateFields'])
            ->whereNumber('brandId');
        Route::get('brands/{brandId}/custom-fields', [BrandController::class, 'customFields'])
            ->whereNumber('brandId');
        Route::put('brands/{brandId}/custom-fields', [BrandUpdateController::class, 'updateCustomFields'])
            ->whereNumber('brandId')
            ->middleware(EnsureCustomFieldsWritableMiddleware::using(CustomFieldItemType::Brand));
        Route::post('brands/refresh', [BrandUpdateController::class, 'refreshAll']);
        Route::post('brands/{brandId}/refresh', [BrandUpdateController::class, 'refresh'])
            ->whereNumber('brandId');

        Route::get('filter-groups', [FilterGroupController::class, 'index']);

        Route::get('suppliers/names', SupplierNamesController::class);

        Route::prefix('clickup')->group(static function (): void {
            Route::post('api-key', [ClickUpAuthController::class, 'save']);
            Route::get('api-key', [ClickUpAuthController::class, 'info']);
            Route::delete('api-key', [ClickUpAuthController::class, 'delete']);

            Route::get('tasks', [ClickUpTaskController::class, 'index']);
            Route::post('tasks/{taskId}/complete', [ClickUpTaskController::class, 'complete']);
        });

        Route::post('conversions/lead', LeadConversionController::class);
        Route::post('conversions/quote', QuoteConversionController::class);

        Route::get('catalog/custom-field-definitions', [CustomFieldDefinitionController::class, 'index']);
        Route::get('catalog/custom-field-definitions/{definitionId}', [CustomFieldDefinitionController::class, 'show'])
            ->whereNumber('definitionId');
        Route::put('catalog/custom-field-definitions/{definitionUuid}/general-settings', CustomFieldGeneralSettingsController::class)
            ->whereUuid('definitionUuid')
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminArea));
        Route::put('catalog/custom-field-definitions/{definitionUuid}/product-settings', CustomFieldProductSettingsController::class)
            ->whereUuid('definitionUuid')
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminArea));

        Route::get('checkout/basket-recovery', BasketRecoveryController::class);

        Route::get('quickbooks/orders/failed', ListFailedQuickBooksOrdersController::class)
            ->name('quickbooks.orders.failed');
        Route::get('quickbooks/orders/runs', ListQuickBooksOrderSyncRunsController::class)
            ->name('quickbooks.orders.runs');
        Route::post('quickbooks/orders/sync', SyncQuickBooksOrdersController::class)
            ->name('quickbooks.orders.sync');
        Route::post('quickbooks/orders/sync-range', SyncQuickBooksOrderRangeController::class)
            ->name('quickbooks.orders.sync-range');

        Route::get('quickbooks/mappings', [QuickBooksMappingController::class, 'index'])
            ->name('quickbooks.mappings.index');
        Route::get('quickbooks/mappings/check', [QuickBooksMappingController::class, 'check'])
            ->name('quickbooks.mappings.check');
        Route::get('quickbooks/mappings/{key}/candidates', [QuickBooksMappingController::class, 'candidates'])
            ->name('quickbooks.mappings.candidates');
        Route::put('quickbooks/mappings/{key}', QuickBooksMappingUpdateController::class)
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminArea))
            ->name('quickbooks.mappings.update');

        Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
        Route::get('refunds/failed', [FailedRefundController::class, 'index'])->name('refunds.failed.index');
        Route::post('refunds/failed/{id}/retry', [FailedRefundController::class, 'retry'])
            ->whereUuid('id')
            ->name('refunds.failed.retry');
        Route::get('refunds/{linnworksRefundId}', [RefundController::class, 'show'])
            ->where('linnworksRefundId', '[1-9][0-9]{0,8}')
            ->name('refunds.show');
        Route::post('refunds/{linnworksRefundId}/start', [RefundController::class, 'start'])
            ->where('linnworksRefundId', '[1-9][0-9]{0,8}')
            ->name('refunds.start');

        Route::get('contact-submissions/triage', [ContactSubmissionDashboardController::class, 'triage']);
        Route::get('contact-submissions/awaiting-quote', [ContactSubmissionDashboardController::class, 'awaitingQuote']);
        Route::get('contact-submissions/failed', [ContactSubmissionDashboardController::class, 'failed']);
        Route::get('contact-submissions/completed', [ContactSubmissionDashboardController::class, 'completed']);
        Route::put('contact-submissions/{id}/annotations', [ContactSubmissionDashboardController::class, 'upsertAnnotation'])
            ->whereUuid('id');
        Route::post('contact-submissions/{id}/dismiss', [ContactSubmissionDashboardController::class, 'dismiss'])
            ->whereUuid('id');
        Route::post('contact-submissions/{id}/no-quote-expected', [ContactSubmissionDashboardController::class, 'markNoQuoteExpected'])
            ->whereUuid('id');
    });
