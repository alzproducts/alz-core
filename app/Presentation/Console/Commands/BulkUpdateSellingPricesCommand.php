<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Shopwired\BulkSellingPriceUpdate\DispatchBulkSellingPriceJobsUseCase;
use App\Application\Shopwired\BulkSellingPriceUpdate\Results\BulkSellingPriceDispatchResult;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Console\Parsers\SellingPriceCsvParser;
use Illuminate\Console\Command;

/**
 * ⚠️ PRODUCTION ONLY — writes live ShopWired selling prices. Run against the production
 * worker; a local run would use production ShopWired credentials but the local DB,
 * stranding price periods in the wrong database (prior incident with inventory:update-skus).
 */
final class BulkUpdateSellingPricesCommand extends Command
{
    private const int PREVIEW_ROWS = 10;

    protected $signature = 'catalog:bulk-update-selling-prices
                            {file : Path to CSV file (columns: sku,price; price is gross, VAT-inclusive)}
                            {--dry-run : Validate CSV shape and prices without resolving SKUs or dispatching}';

    protected $description = 'Bulk update ShopWired selling prices from a CSV via queued jobs';

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function handle(DispatchBulkSellingPriceJobsUseCase $useCase, SellingPriceCsvParser $parser): int
    {
        $path = $this->csvPath();
        if (! \is_file($path) || ! \is_readable($path)) {
            $this->error("CSV file not found or not readable: {$path}");
            return self::FAILURE;
        }

        [$commands, $errors] = $parser->parse($path);
        if ($errors !== []) {
            $this->reportRowErrors($errors);
            return self::FAILURE;
        }

        if ($commands === []) {
            $this->error('CSV contained no data rows.');
            return self::FAILURE;
        }

        return $this->dispatchOrPreview($useCase, $commands);
    }

    private function csvPath(): string
    {
        return $this->argument('file');
    }

    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     *
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    private function dispatchOrPreview(DispatchBulkSellingPriceJobsUseCase $useCase, array $commands): int
    {
        if ($this->option('dry-run') === true) {
            $this->renderPreview($commands);

            return self::SUCCESS;
        }

        try {
            $result = $useCase->execute($commands);
        } catch (ValidationFailedException $e) {
            $this->reportUnresolvedSkus($e);

            return self::FAILURE;
        }

        $this->renderSummary($result);

        return self::SUCCESS;
    }

    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     */
    private function renderPreview(array $commands): void
    {
        $rows = [];
        foreach (\array_slice($commands, 0, self::PREVIEW_ROWS) as $command) {
            $rows[] = [$command->sku->value, \number_format($command->price?->toGross() ?? 0.0, 2)];
        }

        $this->info('DRY RUN — no jobs dispatched:');
        $this->newLine();
        $this->table(['SKU', 'Price (inc VAT)'], $rows);
        $this->line(\sprintf('  Totals: %d SKUs (showing first %d)', \count($commands), \count($rows)));
        $this->newLine();
        $this->warn('Dry-run validates CSV shape and VAT round-trip only — it does NOT resolve SKUs to products.');
        $this->warn('Unresolved SKUs are detected on the real run, which fails fast before dispatching any job.');
        $this->warn('Remove --dry-run to dispatch.');
    }

    private function renderSummary(BulkSellingPriceDispatchResult $result): void
    {
        $this->info('✓ Bulk selling price jobs dispatched:');
        $this->table(
            ['Products', 'SKUs', 'Jobs'],
            [[$result->productCount, $result->skuCount, $result->jobsDispatched]],
        );
        $this->line('  Monitor progress: php artisan horizon');
    }

    private function reportUnresolvedSkus(ValidationFailedException $e): void
    {
        $this->error($e->reason . ' — nothing dispatched:');

        /** @var list<string> $unresolved */
        $unresolved = $e->context()['unresolved_skus'] ?? [];
        foreach ($unresolved as $sku) {
            $this->line('  • ' . $sku);
        }
    }

    /**
     * @param list<string> $errors
     */
    private function reportRowErrors(array $errors): void
    {
        $this->error(\sprintf('Found %d invalid row(s) — nothing dispatched:', \count($errors)));
        foreach ($errors as $error) {
            $this->line('  • ' . $error);
        }
    }
}
