<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;

interface GoogleAdsConversionProbeInterface
{
    public const string PROBE_GCLID = 'probe-invalid-gclid-cor-224';

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function probeUpload(): void;
}
