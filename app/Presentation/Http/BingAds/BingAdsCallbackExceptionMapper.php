<?php

declare(strict_types=1);

namespace App\Presentation\Http\BingAds;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class BingAdsCallbackExceptionMapper
{
    public static function render(Throwable $e, Request $request): ?Response
    {
        if ($e instanceof HttpExceptionInterface || !$request->routeIs('bingads.callback')) {
            return null;
        }

        return new Response(
            'Bing Ads connection failed. Run php artisan bingads:connect and try again.',
            Response::HTTP_BAD_GATEWAY,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }
}
