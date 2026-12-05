<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Contracts\Linnworks\LinnworksBackfillDispatcherInterface;
use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\UseCases\BackfillLinnworksOrdersUseCase;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Shared\ValueObjects\DateFormat;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;
use Illuminate\Console\Command;
use ValueError;

final class BackfillLinnworksOrdersCommand extends Command
{
    protected $signature = 'linnworks:backfill-orders
                            {--from= : Start date (Y-m-d) — REQUIRED}
                            {--to= : End date (Y-m-d) — REQUIRED}
                            {--dry-run : Show order count without syncing}
                            {--queue : Dispatch to queue instead of running inline}';

    protected $description = 'Backfill Linnworks orders for a specific date range via SQL API';

    /**
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws ValueError
     */
    public function handle(
        BackfillLinnworksOrdersUseCase $useCase,
        OrderDashboardsClientInterface $dashboardsClient,
        LinnworksBackfillDispatcherInterface $dispatcher,
    ): int {
        $dates = $this->parseDateRange();

        if ($dates === null) {
            return self::FAILURE;
        }

        [$from, $to] = $dates;

        if ($this->option('queue') === true) {
            return $this->dispatchToQueue($dispatcher, $from, $to);
        }

        return $this->executeWithDates($useCase, $dashboardsClient, $from, $to);
    }

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable}|null
     *
     * @throws ValueError
     */
    private function parseDateRange(): ?array
    {
        $rawDates = $this->extractDateStrings();

        if ($rawDates === null) {
            return null;
        }

        return $this->createValidatedDates($rawDates[0], $rawDates[1]);
    }

    /**
     * @return array{string, string}|null
     */
    private function extractDateStrings(): ?array
    {
        $fromStr = $this->option('from');
        $toStr = $this->option('to');

        if (!\is_string($fromStr) || $fromStr === '' || !\is_string($toStr) || $toStr === '') {
            $this->error('Both --from and --to are required (format: Y-m-d)');

            return null;
        }

        return [$fromStr, $toStr];
    }

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable}|null
     *
     * @throws ValueError
     */
    private function createValidatedDates(string $fromStr, string $toStr): ?array
    {
        $from = DateTimeImmutable::createFromFormat('Y-m-d', $fromStr);
        $to = DateTimeImmutable::createFromFormat('Y-m-d', $toStr);

        if ($from === false || $to === false) {
            $this->error('Invalid date format. Use Y-m-d (e.g., 2025-01-15)');

            return null;
        }

        [$from, $to] = [$from->setTime(0, 0), $to->setTime(0, 0)];

        if ($from >= $to) {
            $this->error('--from must be before --to');

            return null;
        }

        return [$from, $to];
    }

    /**
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    private function executeWithDates(
        BackfillLinnworksOrdersUseCase $useCase,
        OrderDashboardsClientInterface $dashboardsClient,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): int {
        $orderIds = $this->queryOrderIds($dashboardsClient, $from, $to);

        if ($orderIds === []) {
            $this->warn('No orders found in the specified date range.');

            return self::SUCCESS;
        }

        return $this->confirmAndRunBackfill($useCase, $orderIds);
    }

    /**
     * @param list<Guid> $orderIds
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    private function confirmAndRunBackfill(BackfillLinnworksOrdersUseCase $useCase, array $orderIds): int
    {
        $this->info('Found ' . \count($orderIds) . ' orders in date range.');

        if ($this->option('dry-run') === true) {
            $this->warn('Dry run — no orders synced. Remove --dry-run to execute.');

            return self::SUCCESS;
        }

        return $this->runBackfill($useCase, $orderIds);
    }

    /**
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    private function queryOrderIds(
        OrderDashboardsClientInterface $dashboardsClient,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $this->info("Querying Linnworks SQL API for order IDs ({$from->format(DateFormat::DEFAULT_DATE_FORMAT)} to {$to->format(DateFormat::DEFAULT_DATE_FORMAT)})...");

        return $dashboardsClient->getProcessedOrderIdsByOrderDate($from, $to);
    }

    /**
     * @param list<Guid> $orderIds
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    private function runBackfill(BackfillLinnworksOrdersUseCase $useCase, array $orderIds): int
    {
        $this->info('Backfilling ' . \count($orderIds) . ' orders...');
        $result = $useCase->execute($orderIds);

        $this->info("Backfill complete: {$result->saved} saved, {$result->failed} failed (of {$result->fetched} fetched).");

        if ($result->hasFailures()) {
            $this->warn('Failed order IDs: ' . \implode(', ', $result->failedReferences));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function dispatchToQueue(
        LinnworksBackfillDispatcherInterface $dispatcher,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): int {
        $dispatcher->dispatchDateRangeBackfill($from, $to);

        $this->info("Dispatched backfill job to queue ({$from->format(DateFormat::DEFAULT_DATE_FORMAT)} to {$to->format(DateFormat::DEFAULT_DATE_FORMAT)}).");

        return self::SUCCESS;
    }
}
