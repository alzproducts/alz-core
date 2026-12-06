<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion;

use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Data\InvalidFormatException;

interface AdPlatformConversionAdapterInterface
{
    public function platform(): AdPlatform;

    public function supports(ConversionType $type): bool;

    public function extractUnvalidatedClickId(MarketingAttribution $attribution): ?string;

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws UnsupportedConversionTypeException
     * @throws InvalidFormatException
     */
    public function upload(ConversionType $type, ConversionUploadDTO $data): void;
}
