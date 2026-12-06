<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\Commands;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\ValueObjects\Uuid;

final readonly class CallLeadConversionCommand
{
    public function __construct(
        public Uuid $visitId,
        public Uuid $actionId,
        public PhoneNumberE164 $callerPhone,
        public AdPlatform $platform,
    ) {}
}
