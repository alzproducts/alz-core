<?php

declare(strict_types=1);

namespace App\Application\Catalog\AdsExclude;

use App\Domain\Exceptions\InvalidConfigurationException;

/**
 * The monthly Ads Exclude rule's tuning values, from catalog.ads_exclude in config. A parent product is excluded when its
 * PMax spend reaches minPmaxSpend and at least its web gross profit, over the window and over the recent months alike
 * (with some recent spend), it has no account sale in the window, it is not in skippedCategoryId and it is not a credit
 * tier 1 or 2 product.
 */
final readonly class AdsExcludeRuleParams
{
    /** The custom_label_3 value the theme feed turns into excluded_destination; it stays in code to match the feed. */
    public const string LABEL = 'Ads Exclude';

    private const string CONFIG_KEY = 'catalog.ads_exclude';

    /**
     * @param positive-int $pmaxCampaignId
     * @param positive-int $windowMonths
     * @param positive-int $recentMonths
     * @param numeric-string $minPmaxSpend
     * @param positive-int $skippedCategoryId
     */
    public function __construct(
        public int $pmaxCampaignId,
        public int $windowMonths,
        public int $recentMonths,
        public string $minPmaxSpend,
        public int $skippedCategoryId,
    ) {}

    /**
     * @throws InvalidConfigurationException
     */
    public static function fromConfig(mixed $config): self
    {
        if (! \is_array($config)) {
            throw new InvalidConfigurationException(self::CONFIG_KEY, self::CONFIG_KEY . ' must be an array');
        }

        $windowMonths = self::positiveInt($config, 'window_months');

        return new self(
            pmaxCampaignId: self::positiveInt($config, 'pmax_campaign_id'),
            windowMonths: $windowMonths,
            recentMonths: self::recentMonths($config, $windowMonths),
            minPmaxSpend: self::amount($config, 'min_pmax_spend'),
            skippedCategoryId: self::positiveInt($config, 'skipped_category_id'),
        );
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return positive-int
     *
     * @throws InvalidConfigurationException
     */
    private static function positiveInt(array $config, string $key): int
    {
        $value = $config[$key] ?? null;

        if (! \is_int($value) || $value < 1) {
            throw new InvalidConfigurationException(self::CONFIG_KEY . ".{$key}", self::CONFIG_KEY . ".{$key} must be a positive integer");
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return positive-int
     *
     * @throws InvalidConfigurationException
     */
    private static function recentMonths(array $config, int $windowMonths): int
    {
        $recentMonths = self::positiveInt($config, 'recent_months');

        if ($recentMonths > $windowMonths) {
            throw new InvalidConfigurationException(
                self::CONFIG_KEY . '.recent_months',
                self::CONFIG_KEY . '.recent_months must not exceed ' . self::CONFIG_KEY . '.window_months',
            );
        }

        return $recentMonths;
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return numeric-string
     *
     * @throws InvalidConfigurationException
     */
    private static function amount(array $config, string $key): string
    {
        $value = $config[$key] ?? null;

        if (! \is_string($value) || ! \is_numeric($value) || \preg_match('/^\d+(\.\d{1,2})?$/', $value) !== 1) {
            throw new InvalidConfigurationException(self::CONFIG_KEY . ".{$key}", self::CONFIG_KEY . ".{$key} must be a non-negative amount such as 20.00");
        }

        return $value;
    }
}
