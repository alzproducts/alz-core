<?php

declare(strict_types=1);

namespace App\Infrastructure\Phone;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final readonly class PhoneNormalisationService
{
    private PhoneNumberUtil $phoneUtil;

    public function __construct()
    {
        $this->phoneUtil = PhoneNumberUtil::getInstance();
    }

    public function toE164(?string $phone, string $defaultRegion = 'GB'): ?string
    {
        if ($phone === null || \mb_trim($phone) === '') {
            return null;
        }

        try {
            $parsed = $this->phoneUtil->parse(\mb_trim($phone), $defaultRegion);
        } catch (NumberParseException) {
            return null;
        }

        return $this->phoneUtil->isValidNumber($parsed)
            ? $this->phoneUtil->format($parsed, PhoneNumberFormat::E164)
            : null;
    }
}
