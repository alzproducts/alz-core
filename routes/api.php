<?php

declare(strict_types=1);

use App\Domain\Access\Enums\RoleTier;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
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
use App\Presentation\Http\Api\Controllers\CustomFieldDefinitionController;
use App\Presentation\Http\Api\Controllers\CustomFieldGeneralSettingsController;
use App\Presentation\Http\Api\Controllers\CustomFieldProductSettingsController;
use App\Presentation\Http\Api\Controllers\FilterGroupController;
use App\Presentation\Http\Api\Controllers\ListFailedQuickBooksOrdersController;
use App\Presentation\Http\Api\Controllers\ListQuickBooksOrderSyncRunsController;
use App\Presentation\Http\Api\Controllers\OrderStatusSummaryController;
use App\Presentation\Http\Api\Controllers\ProductController;
use App\Presentation\Http\Api\Controllers\ProductInventoryUpdateController;
use App\Presentation\Http\Api\Controllers\ProductPricingUpdateController;
use App\Presentation\Http\Api\Controllers\ProductProfitReportController;
use App\Presentation\Http\Api\Controllers\ProductRefreshController;
use App\Presentation\Http\Api\Controllers\ProductUpdateController;
use App\Presentation\Http\Api\Controllers\QuickBooksMappingController;
use App\Presentation\Http\Api\Controllers\QuickBooksMappingUpdateController;
use App\Presentation\Http\Api\Controllers\SyncQuickBooksOrderRangeController;
use App\Presentation\Http\Api\Controllers\SyncQuickBooksOrdersController;
use App\Presentation\Http\Api\Controllers\VariationController;
use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use App\Presentation\Http\Checkout\Controllers\BasketRecoveryController;
use App\Presentation\Http\Checkout\Controllers\CheckoutSnapshotController;
use App\Presentation\Http\ContactForm\Controllers\ContactFormController;
use App\Presentation\Http\HelpScout\Controllers\ConversationsController;
use App\Presentation\Http\HelpScout\Controllers\ProfileController;
use App\Presentation\Http\HelpScout\Middleware\DetectRefreshMiddleware;
use App\Presentation\Http\HelpScout\Middleware\HandleHelpScoutExceptionsMiddleware;
use App\Presentation\Http\Middleware\AuthenticateServiceCallerMiddleware;
use App\Presentation\Http\Middleware\EnsureRoleTierMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use App\Presentation\Http\Middleware\RejectHoneypotMiddleware;
use App\Presentation\Http\Middleware\VerifyShopwiredWebhookSignatureMiddleware;
use App\Presentation\Http\Middleware\VerifyTwilioWebhookSignatureMiddleware;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookBrandController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookCategoryController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookCustomerController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookOrderController;
use App\Presentation\Http\Shopwired\Webhooks\Controllers\ShopwiredWebhookProductController;
use App\Presentation\Http\Twilio\Webhooks\Controllers\TwilioCallStartedController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API Routes (No Authentication)
|--------------------------------------------------------------------------
|
| These routes are publicly accessible for external form submissions.
| Protected by rate limiting and honeypot spam detection.
|
*/

Route::middleware([
    'throttle:public-default',
    RejectHoneypotMiddleware::class,
])->group(static function (): void {
    Route::post('contact', ContactFormController::class);
});

/*
|--------------------------------------------------------------------------
| Public Server-Side Capture Endpoints (No Authentication)
|--------------------------------------------------------------------------
|
| Fire-and-forget endpoints called by the storefront before/around checkout.
| - checkout/snapshot: pre-checkout basket state (Safari/Apple basket_comments workaround).
| - display-number: assigns a rotating tracking number per landing visit.
| IP/UA are captured server-side from the request.
|
*/

Route::middleware([
    'throttle:public-default',
])->group(static function (): void {
    Route::post('checkout/snapshot', CheckoutSnapshotController::class);
    Route::post('display-number', AssignTrackingNumberController::class);
});

/*
|--------------------------------------------------------------------------
| ShopWired Webhook Routes
|--------------------------------------------------------------------------
|
| Authenticated via HMAC signature verification (not JWT).
| VerifyShopwiredWebhookSignatureMiddleware validates the X-ShopWired-Signature header.
|
*/

Route::prefix('webhooks/shopwired')
    ->middleware(['throttle:webhooks', VerifyShopwiredWebhookSignatureMiddleware::class])
    ->group(static function (): void {
        Route::post('orders', ShopwiredWebhookOrderController::class);
        Route::post('products', ShopwiredWebhookProductController::class);
        Route::post('customers', ShopwiredWebhookCustomerController::class);
        Route::post('categories', ShopwiredWebhookCategoryController::class);
        Route::post('brands', ShopwiredWebhookBrandController::class);
    });

/*
|--------------------------------------------------------------------------
| Twilio Webhook Routes
|--------------------------------------------------------------------------
|
| Authenticated via HMAC-SHA1 signature verification using the Twilio
| account auth token (X-Twilio-Signature header).
|
*/

Route::prefix('webhooks/twilio')
    ->middleware(['throttle:webhooks', VerifyTwilioWebhookSignatureMiddleware::class])
    ->group(static function (): void {
        Route::post('call-started', TwilioCallStartedController::class);
    });

/*
|--------------------------------------------------------------------------
| Service Caller Routes
|--------------------------------------------------------------------------
|
| Called by a named service caller with its own bearer token and IP
| allowlist (config/service-callers.php, docs/adr/0023), never a JWT.
|
*/

Route::middleware([
    'throttle:api',
    AuthenticateServiceCallerMiddleware::using('alz_connect'),
])->group(static function (): void {
    Route::get('orders/status-summary', OrderStatusSummaryController::class);
});

/*
|--------------------------------------------------------------------------
| Authenticated API Routes
|--------------------------------------------------------------------------
|
| All routes below are protected by Supabase JWT authentication.
| Each request must include a valid Bearer token in the Authorization header.
|
| Rate limiting: 60 requests per minute per authenticated user
|
*/

Route::middleware([
    'throttle:api',
    ValidateSupabaseJwtMiddleware::class,
    SentryUserContextMiddleware::class, // Must be AFTER JWT middleware
])->group(static function (): void {

    // Test route to verify authentication is working
    Route::get('user', static fn(AuthenticatedUser $user): array => [
        'user_id' => $user->id,
        'email' => $user->email,
    ]);

    /*
    |--------------------------------------------------------------------------
    | HelpScout Endpoints
    |--------------------------------------------------------------------------
    |
    | Dashboard widget APIs for customer service conversations.
    | GET returns cached data; POST invalidates cache + fetches fresh.
    | DetectRefreshMiddleware converts HTTP verb to forceRefresh attribute.
    |
    */
    Route::prefix('helpscout')->middleware([
        HandleHelpScoutExceptionsMiddleware::class,
        EnsureUserApprovedMiddleware::class,
        EnsureRoleTierMiddleware::using(RoleTier::Staff),
    ])->group(static function (): void {
        Route::prefix('conversations')->middleware(DetectRefreshMiddleware::class)->group(static function (): void {
            Route::match(['get', 'post'], 'assigned', [ConversationsController::class, 'assigned']);
            Route::match(['get', 'post'], 'todos', [ConversationsController::class, 'todos']);
            Route::match(['get', 'post'], 'negative-reviews', [ConversationsController::class, 'negativeReviews']);
            Route::match(['get', 'post'], 'escalations', [ConversationsController::class, 'escalations']);
        });

        /*
        |--------------------------------------------------------------------------
        | HelpScout User Endpoints
        |--------------------------------------------------------------------------
        |
        | User identity and connection status for settings page.
        |
        */
        Route::prefix('user')->group(static function (): void {
            Route::get('profile', ProfileController::class);
        });
    });

});

/*
|--------------------------------------------------------------------------
| Consumer API Routes (Supabase Auth + Approval Gate)
|--------------------------------------------------------------------------
|
| Domain-centric endpoints for the frontend application.
| Auth: JWT + approval check (no RLS context — see issue for RLS design).
|
*/

Route::middleware([
    ValidateSupabaseJwtMiddleware::class,
    EnsureUserApprovedMiddleware::class,
    'throttle:api',
    EnsureRoleTierMiddleware::using(RoleTier::Staff),
    SentryUserContextMiddleware::class,
])
    ->group(static function (): void {
        // Product endpoints
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{productId}', [ProductController::class, 'show'])
            ->whereNumber('productId');
        Route::put('products/{productId}', [ProductUpdateController::class, 'updateFields'])
            ->whereNumber('productId');
        Route::get('products/{productId}/custom-fields', [ProductController::class, 'customFields'])
            ->whereNumber('productId');
        Route::put('products/{productId}/custom-fields', [ProductUpdateController::class, 'updateCustomFields'])
            ->whereNumber('productId');
        Route::put('products/{productId}/prices', [ProductPricingUpdateController::class, 'updatePrices'])
            ->whereNumber('productId');
        Route::post('products/refresh', [ProductRefreshController::class, 'refreshAll']);
        Route::post('products/{productId}/refresh', [ProductRefreshController::class, 'refresh'])
            ->whereNumber('productId');
        Route::post('products/{productId}/generate-variant-skus', [ProductUpdateController::class, 'generateVariantSkus'])
            ->whereNumber('productId');
        Route::post('products/free-delivery', [ProductUpdateController::class, 'updateFreeDelivery']);
        Route::put('products/cost-prices', [ProductPricingUpdateController::class, 'updateCostPrices']);
        Route::put('products/inventory', [ProductInventoryUpdateController::class, 'update']);

        // Report endpoints
        Route::get('reports/product-profit', ProductProfitReportController::class);

        // Variation endpoints
        Route::get('products/variations', [VariationController::class, 'index']);

        // Category endpoints
        Route::get('categories', [CategoryController::class, 'index']);
        Route::get('categories/{categoryId}', [CategoryController::class, 'show'])
            ->whereNumber('categoryId');
        Route::put('categories/{categoryId}', [CategoryUpdateController::class, 'updateFields'])
            ->whereNumber('categoryId');
        Route::get('categories/{categoryId}/custom-fields', [CategoryController::class, 'customFields'])
            ->whereNumber('categoryId');
        Route::put('categories/{categoryId}/custom-fields', [CategoryUpdateController::class, 'updateCustomFields'])
            ->whereNumber('categoryId');
        Route::post('categories/refresh', [CategoryUpdateController::class, 'refreshAll']);
        Route::post('categories/{categoryId}/refresh', [CategoryUpdateController::class, 'refresh'])
            ->whereNumber('categoryId');

        // Brand endpoints
        Route::get('brands', [BrandController::class, 'index']);
        Route::get('brands/{brandId}', [BrandController::class, 'show'])
            ->whereNumber('brandId');
        Route::put('brands/{brandId}', [BrandUpdateController::class, 'updateFields'])
            ->whereNumber('brandId');
        Route::get('brands/{brandId}/custom-fields', [BrandController::class, 'customFields'])
            ->whereNumber('brandId');
        Route::put('brands/{brandId}/custom-fields', [BrandUpdateController::class, 'updateCustomFields'])
            ->whereNumber('brandId');
        Route::post('brands/refresh', [BrandUpdateController::class, 'refreshAll']);
        Route::post('brands/{brandId}/refresh', [BrandUpdateController::class, 'refresh'])
            ->whereNumber('brandId');

        Route::get('filter-groups', [FilterGroupController::class, 'index']);

        // ClickUp endpoints
        Route::prefix('clickup')->group(static function (): void {
            Route::post('api-key', [ClickUpAuthController::class, 'save']);
            Route::get('api-key', [ClickUpAuthController::class, 'info']);
            Route::delete('api-key', [ClickUpAuthController::class, 'delete']);

            Route::get('tasks', [ClickUpTaskController::class, 'index']);
            Route::post('tasks/{taskId}/complete', [ClickUpTaskController::class, 'complete']);
        });

        // Conversion endpoints
        Route::post('conversions/lead', LeadConversionController::class);
        Route::post('conversions/quote', QuoteConversionController::class);

        // Custom field definition endpoints (catalog)
        Route::get('catalog/custom-field-definitions', [CustomFieldDefinitionController::class, 'index']);
        Route::get('catalog/custom-field-definitions/{definitionId}', [CustomFieldDefinitionController::class, 'show'])
            ->whereNumber('definitionId');
        Route::put('catalog/custom-field-definitions/{definitionUuid}/general-settings', CustomFieldGeneralSettingsController::class)
            ->whereUuid('definitionUuid')
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminArea));
        Route::put('catalog/custom-field-definitions/{definitionUuid}/product-settings', CustomFieldProductSettingsController::class)
            ->whereUuid('definitionUuid')
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminArea));

        // Checkout endpoints
        Route::get('checkout/basket-recovery', BasketRecoveryController::class);

        // QuickBooks order sync
        Route::get('quickbooks/orders/failed', ListFailedQuickBooksOrdersController::class)
            ->name('quickbooks.orders.failed');
        Route::get('quickbooks/orders/runs', ListQuickBooksOrderSyncRunsController::class)
            ->name('quickbooks.orders.runs');
        Route::post('quickbooks/orders/sync', SyncQuickBooksOrdersController::class)
            ->name('quickbooks.orders.sync');
        Route::post('quickbooks/orders/sync-range', SyncQuickBooksOrderRangeController::class)
            ->name('quickbooks.orders.sync-range');

        // QuickBooks mappings: check stays above the {key} routes so it is never read as a key.
        Route::get('quickbooks/mappings', [QuickBooksMappingController::class, 'index'])
            ->name('quickbooks.mappings.index');
        Route::get('quickbooks/mappings/check', [QuickBooksMappingController::class, 'check'])
            ->name('quickbooks.mappings.check');
        Route::get('quickbooks/mappings/{key}/candidates', [QuickBooksMappingController::class, 'candidates'])
            ->name('quickbooks.mappings.candidates');
        Route::put('quickbooks/mappings/{key}', QuickBooksMappingUpdateController::class)
            ->middleware(EnsureRoleTierMiddleware::using(RoleTier::AdminArea))
            ->name('quickbooks.mappings.update');

        // Contact submissions dashboard — staff-only, requires admin approval.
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
