<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion;

use App\Application\Conversion\GoogleAdsProbeResultDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

interface GoogleAdsConversionProbeInterface
{
    public const string PROBE_GCLID = 'probe-invalid-gclid-cor-224';

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function probeUpload(): GoogleAdsProbeResultDTO;
}
