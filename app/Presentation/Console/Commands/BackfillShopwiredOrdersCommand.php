<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Shopwired\Enums\OrderBackfillTrigger;
use App\Application\Shopwired\Resolvers\OrderMonthRangesResolver;
use App\Application\Shopwired\UseCases\BackfillShopwiredOrdersUseCase;
use App\Domain\Shared\ValueObjects\DateFormat;
use App\Domain\ValueObjects\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class BackfillShopwiredOrdersCommand extends Command
{
    protected $signature = 'shopwired:backfill-orders
                            {--months=12 : Number of months to sync}
                            {--offset=0 : Month offset (0 = include current partial month up to now, 1 = start from last complete month)}
                            {--dry-run : Show what would be dispatched without dispatching}';

    protected $description = 'Backfill historical orders from ShopWired API';

    public function handle(BackfillShopwiredOrdersUseCase $dispatchUseCase, OrderMonthRangesResolver $monthRanges): int
    {
        $months = (int) $this->option('months');
        $offset = (int) $this->option('offset');

        $validationError = $this->validateOptions($months, $offset);
        if ($validationError !== null) {
            $this->error($validationError);
            return self::FAILURE;
        }

        $ranges = $monthRanges->latest($months, $offset, CarbonImmutable::now()->toDateTimeImmutable());
        $dryRun = $this->option('dry-run') === true;
        $this->info($dryRun ? 'DRY RUN - Would dispatch:' : "Dispatching {$months} monthly sync jobs...");
        $this->newLine();
        $this->table(['#', 'From', 'To', 'Period'], $this->buildJobTable($ranges, $offset));

        return $dryRun ? $this->displayDryRunNotice() : $this->dispatchJobs($dispatchUseCase, $ranges);
    }

    private function validateOptions(int $months, int $offset): ?string
    {
        if ($months < 1) {
            return '--months must be at least 1';
        }

        return $offset < 0 ? '--offset cannot be negative' : null;
    }

    private function displayDryRunNotice(): int
    {
        $this->newLine();
        $this->warn('No jobs dispatched (dry run). Remove --dry-run to execute.');

        return self::SUCCESS;
    }

    /**
     * @param list<DateRange> $ranges
     */
    private function dispatchJobs(BackfillShopwiredOrdersUseCase $dispatchUseCase, array $ranges): int
    {
        $this->newLine();
        $dispatched = $dispatchUseCase->execute($ranges, OrderBackfillTrigger::Command);
        $this->info("✓ {$dispatched} jobs dispatched to queue.");
        $this->line('  Monitor progress: php artisan horizon');

        return self::SUCCESS;
    }

    private static function isPartialMonth(int $monthsAgo): bool
    {
        return $monthsAgo === 0;
    }

    /**
     * @param list<DateRange> $ranges
     *
     * @return list<array{int, string, string, string}>
     */
    private function buildJobTable(array $ranges, int $offset): array
    {
        $rows = [];

        foreach ($ranges as $i => $range) {
            $rows[] = $this->buildTableRow($range, $i, $offset + $i);
        }

        return $rows;
    }

    /**
     * @return array{int, string, string, string}
     */
    private function buildTableRow(DateRange $range, int $index, int $monthsAgo): array
    {
        $from = CarbonImmutable::instance($range->from);
        $to = CarbonImmutable::instance($range->to);

        $period = self::isPartialMonth($monthsAgo)
            ? $from->format('M Y') . ' (partial)'
            : $from->format('M Y');

        return [$index + 1, $from->format(DateFormat::DEFAULT_DATE_TIME_FORMAT), $to->format(DateFormat::DEFAULT_DATE_TIME_FORMAT), $period];
    }
}
