<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Conversion\ConversionUploadDTO;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Phone\PhoneNormalisationService;
use DateTimeZone;
use Microsoft\MsAds\Rest\Model\CampaignManagementService\OfflineConversion;
use Webmozart\Assert\Assert;

final readonly class BingAdsConversionService
{
    private const string PLATFORM_NAME = 'Bing Ads';

    private const array GMAIL_DOMAINS = ['gmail.com', 'googlemail.com'];

    public function __construct(
        private BingAdsConversionClient $client,
        private BingAdsConfig $config,
        private PhoneNormalisationService $phoneNormalisationService,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws UnsupportedConversionTypeException
     */
    public function uploadOfflineConversion(ConversionType $type, ConversionUploadDTO $data): void
    {
        $conversion = $this->buildOfflineConversion($type, $data);

        $this->client->uploadOfflineConversion($conversion);
    }

    /**
     * @throws UnsupportedConversionTypeException
     */
    private function buildOfflineConversion(ConversionType $type, ConversionUploadDTO $data): OfflineConversion
    {
        $fields = [
            'ConversionName' => $this->resolveGoalName($type),
            // The Z-suffix string sidesteps the SDK serializer's `instanceof \DateTime` check (which excludes
            // DateTimeImmutable) by passing through the scalar branch.
            'ConversionTime' => $data->convertedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'MicrosoftClickId' => $data->clickId,
            ...$this->buildEmailMatchFields($data),
            ...$this->buildEnhancedMatchFields($data),
            ...$this->buildConversionValueFields($data),
        ];

        Assert::true(
            isset($fields['HashedEmailAddress']) || isset($fields['HashedPhoneNumber']),
            'At least one user identifier (email or valid phone) must resolve',
        );
        return new OfflineConversion($fields);
    }

    /**
     * @return array<string, string>
     */
    private function buildEmailMatchFields(ConversionUploadDTO $data): array
    {
        if ($data->email === null) {
            return [];
        }

        return ['HashedEmailAddress' => self::hashEmail($data->email)];
    }

    /**
     * @return array<string, string>
     */
    private function buildEnhancedMatchFields(ConversionUploadDTO $data): array
    {
        if ($data->phone === null) {
            return [];
        }

        $e164 = $this->phoneNormalisationService->toE164($data->phone);

        if ($e164 === null) {
            return [];
        }

        return ['HashedPhoneNumber' => self::hashPhone($e164)];
    }

    /**
     * @return array<string, string|float>
     */
    private function buildConversionValueFields(ConversionUploadDTO $data): array
    {
        if ($data->value === null) {
            return [];
        }

        return [
            'ConversionValue' => $data->value->toNet(),
            'ConversionCurrencyCode' => $data->value->currency,
        ];
    }

    /**
     * @throws UnsupportedConversionTypeException
     */
    private function resolveGoalName(ConversionType $type): string
    {
        $goalName = match ($type) {
            ConversionType::LeadReceived => $this->config->offlineLeadConversionGoalName,
            ConversionType::QuoteIssued => throw new UnsupportedConversionTypeException($type, self::PLATFORM_NAME),
        };

        Assert::notNull(
            $goalName,
            'Bing Ads conversion goal name must be configured before using the conversion client',
        );

        return $goalName;
    }

    private static function hashEmail(string $email): string
    {
        return \hash('sha256', self::normaliseEmail($email));
    }

    private static function normaliseEmail(string $email): string
    {
        $normalised = \mb_strtolower(\mb_trim($email));

        $atPos = \mb_strrpos($normalised, '@');
        if ($atPos === false) {
            return $normalised;
        }

        $local = \mb_substr($normalised, 0, $atPos);
        $domain = \mb_substr($normalised, $atPos + 1);

        return self::stripPlusAliasAndGmailDots($local, $domain) . '@' . $domain;
    }

    private static function stripPlusAliasAndGmailDots(string $local, string $domain): string
    {
        $plusPos = \mb_strpos($local, '+');
        if ($plusPos !== false) {
            $local = \mb_substr($local, 0, $plusPos);
        }

        if (\in_array($domain, self::GMAIL_DOMAINS, true)) {
            $local = \str_replace('.', '', $local);
        }

        return $local;
    }

    private static function hashPhone(string $e164): string
    {
        return \hash('sha256', $e164);
    }
}
