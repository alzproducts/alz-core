<?php

declare(strict_types=1);

use App\Presentation\Http\BingAds\Controllers\BingAdsCallbackController;
use App\Presentation\Http\Controllers\FeedController;
use App\Presentation\Http\Controllers\QueueHealthController;
use App\Presentation\Http\Middleware\HorizonBasicAuthMiddleware;
use App\Presentation\Http\QuickBooks\Controllers\QuickBooksCallbackController;
use Illuminate\Support\Facades\Route;

Route::get('feeds/{prefix}-{guid}.xml', [FeedController::class, 'show'])
    ->name('feeds.show')
    ->where(['prefix' => '[a-z0-9]+', 'guid' => '[a-f0-9]{32}']);

Route::get('ops/queue-health', QueueHealthController::class)
    ->middleware(['throttle:horizon-auth', HorizonBasicAuthMiddleware::class])
    ->name('ops.queue-health');

Route::get('quickbooks/callback', QuickBooksCallbackController::class)
    ->middleware('throttle:public-default')
    ->name('quickbooks.callback');

Route::get('bingads/callback', BingAdsCallbackController::class)
    ->middleware('throttle:public-default')
    ->name('bingads.callback');
