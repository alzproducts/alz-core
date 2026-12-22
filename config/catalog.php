<?php

declare(strict_types=1);

return [
    'list_fragments' => [
        'release' => env(
            'RAILWAY_GIT_COMMIT_SHA',
            in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'dev' : null,
        ),
    ],

    // The monthly Ads Exclude rule (SyncAdsExcludeLabelJob), judged per parent product over rolling London months.
    'ads_exclude' => [
        // [02] Performance Max - All Products.
        'pmax_campaign_id' => (int) env('ADS_EXCLUDE_PMAX_CAMPAIGN_ID', 17595493561),
        'window_months' => (int) env('ADS_EXCLUDE_WINDOW_MONTHS', 12),
        'recent_months' => (int) env('ADS_EXCLUDE_RECENT_MONTHS', 3),
        'min_pmax_spend' => (string) env('ADS_EXCLUDE_MIN_PMAX_SPEND', '20.00'),
        // All Signage & Orientation: signage sells through account customers Google cannot see.
        'skipped_category_id' => (int) env('ADS_EXCLUDE_SKIPPED_CATEGORY_ID', 64912),
    ],

    // Buyer class domain lists kept out of this public repo; the buyer_class_rules migrations seed them as exact rules.
    'buyer_class' => [
        // Comma-separated domains, e.g. "example.co.uk,example.com".
        'staff_domains' => (string) env('BUYER_CLASS_STAFF_DOMAINS', ''),
        'care_home_group_domains' => (string) env('BUYER_CLASS_CARE_HOME_GROUP_DOMAINS', ''),
        'trade_domains' => (string) env('BUYER_CLASS_TRADE_DOMAINS', ''),
    ],
];
