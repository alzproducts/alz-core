<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\AdSpend\UseCases\BackfillAdProductDailySpendUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Shared\ValueObjects\DateFormat;
use App\Domain\ValueObjects\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Queues one product spend sync per platform per calendar month, each platform's months as one chain, oldest first.
 */
final class BackfillAdSpendCommand extends Command
{
    protected $signature = 'ads:backfill-spend
                            {--platform=* : Ad platform to backfill (default: every platform with credentials set)}
                            {--months=12 : Number of months to sync}
                            {--offset=0 : Month offset (0 = include current partial month up to today, 1 = start from last complete month)}
                            {--dry-run : Show what would be dispatched without dispatching}';

    protected $description = 'Backfill ad platform spend per product per day, one queued job per month, one at a time per platform';

    /**
     * @throws RuntimeException
     */
    public function handle(BackfillAdProductDailySpendUseCase $useCase, ProductSpendClientResolverService $clients): int
    {
        $months = (int) $this->option('months');
        $offset = (int) $this->option('offset');
        $platforms = $this->validatedPlatforms($clients->platforms(), $months, $offset);
        if ($platforms === null) {
            return self::FAILURE;
        }

        $ranges = $this->buildRanges(CarbonImmutable::today(), $months, $offset);
        $this->printPlan($platforms, $ranges, $dryRun = $this->option('dry-run') === true);

        $this->newLine();
        if ($dryRun) {
            $this->warn('No jobs dispatched (dry run). Remove --dry-run to execute.');
        } else {
            $this->info('✓ ' . $useCase->execute($platforms, $ranges) . ' jobs dispatched to queue.');
        }

        return self::SUCCESS;
    }

    /**
     * @param list<AdPlatform> $available
     *
     * @return list<AdPlatform>|null null once the error is printed
     */
    private function validatedPlatforms(array $available, int $months, int $offset): ?array
    {
        $platforms = $this->resolvePlatforms($available);
        $error = \is_string($platforms) ? $platforms : $this->validateOptions($months, $offset, $platforms);

        if ($error !== null) {
            $this->error($error);
        }

        return \is_string($platforms) || $error !== null ? null : $platforms;
    }

    /**
     * @param list<AdPlatform> $platforms
     * @param list<DateRange> $ranges
     */
    private function printPlan(array $platforms, array $ranges, bool $dryRun): void
    {
        $this->info($dryRun ? 'DRY RUN - Would dispatch:' : 'Dispatching ' . (\count($ranges) * \count($platforms)) . ' monthly sync jobs...');
        $this->newLine();
        $this->table(['#', 'Platform', 'From', 'To'], $this->buildJobTable($platforms, $ranges));
    }

    /**
     * @param list<AdPlatform> $available
     *
     * @return list<AdPlatform>|string the platforms, or the error for an unknown or unconfigured one
     */
    private function resolvePlatforms(array $available): array|string
    {
        $option = $this->option('platform');
        /** @var list<string> $requested */
        $requested = \is_array($option) ? $option : [];

        if ($requested === []) {
            return $available;
        }

        $platforms = [];
        foreach ($requested as $value) {
            $platform = AdPlatform::tryFrom($value);
            if ($platform === null || !\in_array($platform, $available, true)) {
                return "--platform={$value} is not an ad platform with credentials set";
            }
            $platforms[] = $platform;
        }

        return $platforms;
    }

    /**
     * @param list<AdPlatform> $platforms
     */
    private function validateOptions(int $months, int $offset, array $platforms): ?string
    {
        return match (true) {
            $platforms === [] => 'No ad platform has credentials set',
            $months < 1 => '--months must be at least 1',
            $offset < 0 => '--offset cannot be negative',
            default => null,
        };
    }

    /**
     * @return list<DateRange> oldest first
     */
    private function buildRanges(CarbonImmutable $today, int $months, int $offset): array
    {
        $ranges = [];

        for ($monthsAgo = $offset + $months - 1; $monthsAgo >= $offset; $monthsAgo--) {
            $from = $today->startOfMonth()->subMonthsNoOverflow($monthsAgo);
            $to = $monthsAgo === 0 ? $today : $from->endOfMonth()->startOfDay();
            $ranges[] = new DateRange($from->toDateTimeImmutable(), $to->toDateTimeImmutable());
        }

        return $ranges;
    }

    /**
     * @param list<AdPlatform> $platforms
     * @param list<DateRange> $ranges
     *
     * @return list<array{int, string, string, string}>
     */
    private function buildJobTable(array $platforms, array $ranges): array
    {
        $rows = [];

        foreach ($platforms as $platform) {
            foreach ($ranges as $range) {
                $rows[] = [\count($rows) + 1, $platform->value, $range->from->format(DateFormat::DEFAULT_DATE_FORMAT), $range->to->format(DateFormat::DEFAULT_DATE_FORMAT)];
            }
        }

        return $rows;
    }
}
