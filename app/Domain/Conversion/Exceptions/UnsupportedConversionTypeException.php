<?php

declare(strict_types=1);

namespace App\Domain\Conversion\Exceptions;

use App\Domain\Conversion\Enums\ConversionType;
use LogicException;

final class UnsupportedConversionTypeException extends LogicException
{
    public function __construct(
        public readonly ConversionType $conversionType,
        public readonly string $platform,
    ) {
        parent::__construct('Conversion type not supported by ad platform');
    }

    /**
     * @return array{conversion_type: string, platform: string}
     */
    public function context(): array
    {
        return [
            'conversion_type' => $this->conversionType->value,
            'platform' => $this->platform,
        ];
    }
}
