<?php

declare(strict_types=1);

namespace App\Application\Conversion\Services;

use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\Enums\ConversionType;
use Webmozart\Assert\Assert;

final readonly class AdPlatformAdapterResolverService
{
    /**
     * @param list<AdPlatformConversionAdapterInterface> $adapters
     */
    public function __construct(private array $adapters) {}

    /**
     * @return list<AdPlatform>
     */
    public function eligiblePlatforms(ConversionType $type, MarketingAttribution $attribution): array
    {
        $eligible = [];

        foreach ($this->adapters as $adapter) {
            if ($adapter->supports($type) && $adapter->extractUnvalidatedClickId($attribution) !== null) {
                $eligible[] = $adapter->platform();
            }
        }

        return $eligible;
    }

    /**
     * @return list<AdPlatform>
     */
    public function platformsWithClickId(MarketingAttribution $attribution): array
    {
        $platforms = [];

        foreach ($this->adapters as $adapter) {
            if ($adapter->extractUnvalidatedClickId($attribution) !== null) {
                $platforms[] = $adapter->platform();
            }
        }

        return $platforms;
    }

    public function adapterFor(AdPlatform $platform): AdPlatformConversionAdapterInterface
    {
        $adapter = \array_find(
            $this->adapters,
            static fn(AdPlatformConversionAdapterInterface $candidate): bool => $candidate->platform() === $platform,
        );

        Assert::notNull($adapter, 'No conversion adapter is registered for the requested ad platform');

        return $adapter;
    }
}
