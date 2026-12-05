<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use DateTimeInterface;
use Google\Ads\GoogleAds\V25\Common\UserIdentifier;
use Google\Ads\GoogleAds\V25\Services\ClickConversion;

final class GoogleAdsClickConversionBuilder
{
    private const string CONVERSION_DATE_TIME_FORMAT = 'Y-m-d H:i:sP';

    /**
     * @param list<UserIdentifier> $userIdentifiers
     */
    public static function build(
        string $conversionAction,
        string $gclid,
        DateTimeInterface $convertedAt,
        array $userIdentifiers,
    ): ClickConversion {
        $conversion = new ClickConversion();
        $conversion->setConversionAction($conversionAction);
        $conversion->setGclid($gclid);
        $conversion->setConversionDateTime($convertedAt->format(self::CONVERSION_DATE_TIME_FORMAT));
        $conversion->setUserIdentifiers($userIdentifiers);

        return $conversion;
    }

    public static function conversionAction(string $customerId, string $actionId): string
    {
        return \sprintf('customers/%s/conversionActions/%s', $customerId, $actionId);
    }

    public static function hashedEmailIdentifier(string $email): UserIdentifier
    {
        $identifier = new UserIdentifier();
        $identifier->setHashedEmail(\hash('sha256', \mb_strtolower(\mb_trim($email))));

        return $identifier;
    }
}
