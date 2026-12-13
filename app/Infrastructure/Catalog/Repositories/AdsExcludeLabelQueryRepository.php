<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\AdsExclude\AdsExcludeLabelChangeDTO;
use App\Application\Catalog\AdsExclude\AdsExcludeRuleParams;
use App\Application\Catalog\Enums\CreditTier;
use App\Application\Contracts\Catalog\AdsExcludeLabelQueryRepositoryInterface;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Database\DatabaseGateway;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Override;

/**
 * Compares each active product's custom_label_3 with the Ads Exclude decision of catalog.ads_exclude_decisions, which
 * holds the rule and its overrides.
 */
final class AdsExcludeLabelQueryRepository implements AdsExcludeLabelQueryRepositoryInterface
{
    private const string SQL = <<<'SQL'
        SELECT d.external_id, d.exclude
        FROM catalog.ads_exclude_decisions(?::date, ?::date, ?::date, ?::bigint, ?::numeric, ?::numeric, ARRAY[?, ?]::text[]) d
        JOIN catalog.products_view pv ON pv.external_id = d.external_id
        WHERE NULLIF(pv.custom_fields->>'custom_label_3', '') IS DISTINCT FROM CASE WHEN d.exclude THEN ? END
        ORDER BY d.external_id
        SQL;

    public function __construct(
        private readonly DatabaseGateway $dbGateway,
        private readonly AdsExcludeRuleParams $params,
    ) {}

    #[Override]
    public function findChanges(DateTimeImmutable $today): array
    {
        /** @var list<object{external_id: int, exclude: bool}> $rows */
        $rows = $this->dbGateway->query(
            fn(): array => $this->dbGateway
                ->connection()
                ->select(self::SQL, $this->bindings($today)),
        );

        return \array_map(
            static fn(object $row): AdsExcludeLabelChangeDTO => new AdsExcludeLabelChangeDTO(
                productId: IntId::from($row->external_id),
                exclude: $row->exclude,
            ),
            $rows,
        );
    }

    /**
     * @return list<int|string>
     */
    private function bindings(DateTimeImmutable $today): array
    {
        $month = CarbonImmutable::instance($today);

        return [
            $month->startOfMonth()->subMonthsNoOverflow($this->params->windowMonths)->format('Y-m-d'),
            $month->startOfMonth()->subMonthsNoOverflow($this->params->recentMonths)->format('Y-m-d'),
            $today->format('Y-m-d'),
            $this->params->pmaxCampaignId,
            $this->params->minPmaxSpend,
            $this->params->maxAccountNetSales,
            CreditTier::Tier1->value,
            CreditTier::Tier2->value,
            AdsExcludeRuleParams::LABEL,
        ];
    }
}
