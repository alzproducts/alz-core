<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Application\Catalog\AdsExclude\AdsExcludeRuleParams;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Providers\CatalogServiceProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see CatalogServiceProvider */
#[CoversNothing]
final class CatalogServiceProviderAdsExcludeTest extends TestCase
{
    #[Test]
    public function the_ads_exclude_rule_params_come_from_config(): void
    {
        \config()->set('catalog.ads_exclude', [
            'pmax_campaign_id' => 42,
            'window_months' => 6,
            'recent_months' => 2,
            'min_pmax_spend' => '35.50',
            'max_account_net_sales' => '150',
        ]);

        $params = $this->app->make(AdsExcludeRuleParams::class);

        $this->assertSame(42, $params->pmaxCampaignId);
        $this->assertSame(6, $params->windowMonths);
        $this->assertSame(2, $params->recentMonths);
        $this->assertSame('35.50', $params->minPmaxSpend);
        $this->assertSame('150', $params->maxAccountNetSales);
    }

    #[Test]
    public function the_defaults_are_the_reviewed_thresholds(): void
    {
        $params = $this->app->make(AdsExcludeRuleParams::class);

        $this->assertSame(17595493561, $params->pmaxCampaignId);
        $this->assertSame(12, $params->windowMonths);
        $this->assertSame(3, $params->recentMonths);
        $this->assertSame('20.00', $params->minPmaxSpend);
        $this->assertSame('200.00', $params->maxAccountNetSales);
    }

    /** @return array<string, array{string, int|string}> */
    public static function invalidValues(): array
    {
        return [
            'zero campaign id' => ['pmax_campaign_id', 0],
            'zero window' => ['window_months', 0],
            'recent months beyond the window' => ['recent_months', 13],
            'non-numeric spend' => ['min_pmax_spend', 'twenty'],
            'negative account sales' => ['max_account_net_sales', '-1'],
        ];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function an_invalid_value_fails_naming_its_key(string $key, int|string $value): void
    {
        \config()->set("catalog.ads_exclude.{$key}", $value);

        try {
            $this->app->make(AdsExcludeRuleParams::class);
            $this->fail('Expected an invalid configuration');
        } catch (InvalidConfigurationException $exception) {
            $this->assertSame("catalog.ads_exclude.{$key}", $exception->configKey);
        }
    }
}
