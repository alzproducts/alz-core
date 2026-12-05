<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Services;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final readonly class PhoneFormatterService
{
    private const string DEFAULT_REGION = 'GB';

    private PhoneNumberUtil $phoneUtil;

    public function __construct()
    {
        $this->phoneUtil = PhoneNumberUtil::getInstance();
    }

    public function format(string $phoneNumber): string
    {
        $trimmed = \mb_trim($phoneNumber);

        if ($trimmed === '') {
            return '';
        }

        try {
            $parsed = $this->phoneUtil->parse($trimmed, self::DEFAULT_REGION);

            if (! $this->phoneUtil->isValidNumber($parsed)) {
                return $trimmed;
            }

            return $this->formatValidNumber($parsed);
        } catch (NumberParseException) {
            return $trimmed;
        }
    }

    private function formatValidNumber(PhoneNumber $parsed): string
    {
        $regionCode = $this->phoneUtil->getRegionCodeForNumber($parsed);

        $format = $regionCode === self::DEFAULT_REGION
            ? PhoneNumberFormat::NATIONAL
            : PhoneNumberFormat::INTERNATIONAL;

        return $this->phoneUtil->format($parsed, $format);
    }

    public function isValid(string $phoneNumber): bool
    {
        $trimmed = \mb_trim($phoneNumber);

        if ($trimmed === '') {
            return false;
        }

        try {
            $parsed = $this->phoneUtil->parse($trimmed, self::DEFAULT_REGION);

            return $this->phoneUtil->isValidNumber($parsed);
        } catch (NumberParseException) {
            return false;
        }
    }
}
