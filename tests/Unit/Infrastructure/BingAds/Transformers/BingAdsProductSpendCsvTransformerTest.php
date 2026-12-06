<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\BingAds\Transformers;

use App\Infrastructure\BingAds\Exceptions\InvalidBingAdsResponseException;
use App\Infrastructure\BingAds\Transformers\BingAdsProductSpendCsvTransformer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BingAdsProductSpendCsvTransformer::class)]
final class BingAdsProductSpendCsvTransformerTest extends TestCase
{
    private const string HEADER = 'TimePeriod,CampaignId,MerchantProductId,Spend,Clicks,Impressions';

    #[Test]
    public function an_empty_report_has_no_rows(): void
    {
        $this->assertSame([], BingAdsProductSpendCsvTransformer::toProductDailySpend(''));
        $this->assertSame([], BingAdsProductSpendCsvTransformer::toProductDailySpend(self::HEADER . "\n"));
    }

    #[Test]
    public function a_report_without_the_merchant_product_id_column_is_rejected(): void
    {
        $this->expectException(InvalidBingAdsResponseException::class);

        BingAdsProductSpendCsvTransformer::toProductDailySpend("TimePeriod,CampaignId,Spend,Clicks,Impressions\n2026-11-03,1,1.20,1,1\n");
    }

    #[Test]
    public function a_negative_spend_is_rejected(): void
    {
        $this->expectException(InvalidBingAdsResponseException::class);

        BingAdsProductSpendCsvTransformer::toProductDailySpend(self::HEADER . "\n2026-11-03,1,ABC-1,-1.20,1,1\n");
    }

    #[Test]
    public function a_date_outside_yyyy_mm_dd_is_rejected(): void
    {
        $this->expectException(InvalidBingAdsResponseException::class);

        BingAdsProductSpendCsvTransformer::toProductDailySpend(self::HEADER . "\n03/11/2026,1,ABC-1,1.20,1,1\n");
    }

    #[Test]
    public function the_same_merchant_product_id_in_two_campaigns_stays_two_rows(): void
    {
        $rows = BingAdsProductSpendCsvTransformer::toProductDailySpend(self::HEADER . "\n2026-11-03,1,ABC-1,1.20,1,1\n2026-11-03,2,ABC-1,0.30,1,1\n");

        $this->assertSame([[1, '1.20'], [2, '0.30']], \array_map(static fn($row): array => [$row->campaignId, $row->cost], $rows));
    }
}
