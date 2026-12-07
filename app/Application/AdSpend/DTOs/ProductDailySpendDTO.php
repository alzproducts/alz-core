<?php

declare(strict_types=1);

namespace App\Application\AdSpend\DTOs;

use Webmozart\Assert\Assert;

/**
 * One ad platform row of spend for one advertised product in one campaign on one day, as the platform returns it.
 */
final readonly class ProductDailySpendDTO
{
    /**
     * @param string $date YYYY-MM-DD, in the ad account's time zone
     * @param string $productItemId the platform's product item id, unchanged (Google lowercases it)
     * @param string $cost decimal, in the ad account's currency
     */
    public function __construct(
        public string $date,
        public int $campaignId,
        public string $productItemId,
        public string $cost,
        public int $clicks,
        public int $impressions,
    ) {
        Assert::regex($date, '/^\d{4}-\d{2}-\d{2}$/', 'Date must be YYYY-MM-DD format');
        Assert::numeric($cost, 'Cost must be numeric');
    }
}
