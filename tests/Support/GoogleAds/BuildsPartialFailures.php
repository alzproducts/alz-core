<?php

declare(strict_types=1);

namespace Tests\Support\GoogleAds;

use Google\Ads\GoogleAds\V25\Errors\ErrorCode;
use Google\Ads\GoogleAds\V25\Errors\GoogleAdsError;
use Google\Ads\GoogleAds\V25\Errors\GoogleAdsFailure;
use Google\Protobuf\Any;
use Google\Rpc\Status;

trait BuildsPartialFailures
{
    private static function statusWithPackedFailure(string $message, ?int ...$conversionUploadErrors): Status
    {
        $errors = [];
        foreach ($conversionUploadErrors as $conversionUploadError) {
            $error = new GoogleAdsError();
            $error->setMessage('The click ID is invalid.');

            if ($conversionUploadError !== null) {
                $errorCode = new ErrorCode();
                $errorCode->setConversionUploadError($conversionUploadError);
                $error->setErrorCode($errorCode);
            }

            $errors[] = $error;
        }

        $failure = new GoogleAdsFailure();
        $failure->setErrors($errors);

        $any = new Any();
        $any->pack($failure);

        $status = new Status();
        $status->setCode(3);
        $status->setMessage($message);
        $status->setDetails([$any]);

        return $status;
    }
}
