<?php

declare(strict_types=1);

namespace App\Application\Catalog\AdsExclude;

/**
 * The monthly Ads Exclude rule (COR-474), judged per ShopWired parent product over rolling London days. A product is
 * excluded when its PMax spend reaches MIN_PMAX_SPEND and at least its web gross profit, over the window and over the
 * recent months alike, while it sells little on account and is not a credit tier 1 or 2 product.
 */
final class AdsExcludeRule
{
    public const string LABEL = 'Ads Exclude';

    /** [02] Performance Max - All Products. */
    public const int PMAX_CAMPAIGN_ID = 17595493561;

    public const int WINDOW_MONTHS = 12;

    public const int RECENT_MONTHS = 3;

    public const string MIN_PMAX_SPEND = '20.00';

    public const string MAX_ACCOUNT_NET_SALES = '200.00';
}
