<?php

declare(strict_types=1);

namespace App\Application\BingAds\Results;

enum BingAdsCallbackResult: string
{
    case Connected = 'connected';
    case InvalidState = 'invalid_state';
    case MissingCode = 'missing_code';
}
