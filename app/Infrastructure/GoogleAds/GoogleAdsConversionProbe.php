<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use App\Application\Contracts\Conversion\GoogleAdsConversionProbeInterface;
use App\Application\Conversion\GoogleAdsProbeResultDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use DateTimeImmutable;
use Google\Ads\GoogleAds\V25\Services\ClickConversion;
use Google\Ads\GoogleAds\V25\Services\UploadClickConversionsRequest;
use Override;
use Webmozart\Assert\Assert;

final readonly class GoogleAdsConversionProbe implements GoogleAdsConversionProbeInterface
{
    private const string NON_ROUTABLE_PROBE_EMAIL = 'conversion-probe@invalid.example';

    public function __construct(
        private GoogleAdsTransport $transport,
        private GoogleAdsConfig $config,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function probeUpload(): GoogleAdsProbeResultDTO
    {
        $request = new UploadClickConversionsRequest();
        $request->setCustomerId($this->config->customerId);
        $request->setConversions([$this->buildProbeConversion()]);
        $request->setPartialFailure(true);
        $request->setValidateOnly(true);

        try {
            $this->transport->uploadClickConversion($request);
        } catch (InvalidApiRequestException $e) {
            return GoogleAdsProbeResultDTO::rejected($e->detail);
        }

        return GoogleAdsProbeResultDTO::accepted();
    }

    private function buildProbeConversion(): ClickConversion
    {
        return GoogleAdsClickConversionBuilder::build(
            GoogleAdsClickConversionBuilder::conversionAction($this->config->customerId, $this->leadConversionActionId()),
            self::PROBE_GCLID,
            new DateTimeImmutable(),
            [GoogleAdsClickConversionBuilder::hashedEmailIdentifier(self::NON_ROUTABLE_PROBE_EMAIL)],
        );
    }

    private function leadConversionActionId(): string
    {
        $actionId = $this->config->leadConversionActionId;

        Assert::notNull(
            $actionId,
            'Google Ads lead conversion action ID must be configured before probing the conversion upload path',
        );

        return $actionId;
    }
}
