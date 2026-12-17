<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Inventory\UseCases\ProcessSkuUpdatesUseCase;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use Illuminate\Console\Command;
use TypeError;
use ValueError;

/**
 * ⚠️ PRODUCTION ONLY: This command modifies LIVE Linnworks and ShopWired data.
 * The audit trail (operations.sku_changes) is critical for tracking changes
 * used in historic sales reports. Running locally writes audit records to your
 * local database while making REAL changes to production systems - leaving no
 * traceable record in production. A human always runs it in production.
 */
final class UpdateSkusCommand extends Command
{
    protected $signature = 'inventory:update-skus
                            {mappings* : SKU mappings in old_sku:new_sku or old_sku:generate format}
                            {--reason=other : Reason for change (shorten_long_sku, fix_sku_mismatch, standardize_format, merge_products, other)}
                            {--dry-run : Show what would be dispatched without dispatching}';

    protected $description = 'Update SKUs across Linnworks and ShopWired';

    /**
     * @throws TypeError
     */
    public function handle(ProcessSkuUpdatesUseCase $dispatchUseCase): int
    {
        $commands = $this->validateAndParseMappings();
        if ($commands === null) {
            return self::FAILURE;
        }

        $dryRun = $this->option('dry-run') === true;
        $this->displaySummary($commands, $dryRun);

        return $dryRun ? $this->displayDryRunNotice() : $this->dispatchSkuJobs($dispatchUseCase, $commands);
    }

    /**
     * @return list<UpdateSkuCommand>|null
     *
     * @throws TypeError
     */
    private function validateAndParseMappings(): ?array
    {
        /** @var list<string> $mappings */
        $mappings = $this->argument('mappings');
        if ($mappings === []) {
            $this->error('At least one SKU mapping is required. Format: old_sku:new_sku or old_sku:generate');
            return null;
        }
        $reasonOption = $this->option('reason');
        $reason = $this->parseReason(\is_string($reasonOption) ? $reasonOption : '');
        if ($reason === null) {
            return null;
        }
        [$commands, $errors] = $this->parseMappings($mappings, $reason);
        if ($errors !== []) {
            $this->displayErrors($errors);
            return null;
        }
        return $commands;
    }

    private function displayDryRunNotice(): int
    {
        $this->newLine();
        $this->warn('No jobs dispatched (dry run). Remove --dry-run to execute.');

        return self::SUCCESS;
    }

    /**
     * @param list<UpdateSkuCommand> $commands
     */
    private function dispatchSkuJobs(ProcessSkuUpdatesUseCase $dispatchUseCase, array $commands): int
    {
        $enqueued = $dispatchUseCase->execute($commands);
        $notEnqueued = \count($commands) - $enqueued;
        $this->newLine();
        $this->info('✓ ' . $enqueued . ' job(s) enqueued.');
        $this->line('  Jobs are serialized - they will execute one at a time.');
        $this->line('  Monitor progress: php artisan horizon');

        if ($notEnqueued > 0) {
            $this->error($notEnqueued . ' mapping(s) were not enqueued; rerun them.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @throws TypeError
     */
    private function parseReason(string $reasonString): ?SkuUpdateReason
    {
        try {
            return SkuUpdateReason::from($reasonString);
        } catch (ValueError) {
            $this->error("Invalid reason: {$reasonString}");
            $this->line('Valid reasons: ' . \implode(', ', \array_column(SkuUpdateReason::cases(), 'value')));

            return null;
        }
    }

    /**
     * @param list<string> $mappings
     *
     * @return array{list<UpdateSkuCommand>, list<string>}
     */
    private function parseMappings(array $mappings, SkuUpdateReason $reason): array
    {
        $commands = [];
        $errors = [];

        foreach ($mappings as $mapping) {
            try {
                $commands[] = self::parseMapping($mapping, $reason);
            } catch (ValidationFailedException $e) {
                $errors[] = $e->reason;
            } catch (InvalidSkuException $e) {
                $errors[] = self::invalidNewSkuMessage($mapping, $e);
            }
        }

        return [$commands, [...$errors, ...self::repeatedSkuErrors($commands)]];
    }

    /**
     * Queued jobs can run in any order, so a run where one mapping depends on another (A:B B:C) or
     * reuses a SKU (A:B A:C) could apply them out of order. Each SKU may appear in one mapping only.
     *
     * @param list<UpdateSkuCommand> $commands
     *
     * @return list<string>
     */
    private static function repeatedSkuErrors(array $commands): array
    {
        /** @var array<string, array{sku: string, count: int}> $seen */
        $seen = [];
        foreach ($commands as $command) {
            $skus = [];
            foreach ([$command->oldSku, $command->newSku?->value] as $sku) {
                if ($sku !== null) {
                    $skus[\mb_strtolower($sku)] = $sku;
                }
            }
            foreach ($skus as $key => $sku) {
                $seen[$key] = ['sku' => $seen[$key]['sku'] ?? $sku, 'count' => ($seen[$key]['count'] ?? 0) + 1];
            }
        }

        return \array_values(\array_map(
            static fn(array $entry): string => "'{$entry['sku']}' - appears in {$entry['count']} mappings; run dependent mappings separately, each after the previous one has finished",
            \array_filter($seen, static fn(array $entry): bool => $entry['count'] > 1),
        ));
    }

    /**
     * @param list<string> $errors
     */
    private function displayErrors(array $errors): void
    {
        $this->error('Invalid mappings:');

        foreach ($errors as $error) {
            $this->line("  - {$error}");
        }
    }

    /**
     * @param list<UpdateSkuCommand> $commands
     */
    private function displaySummary(array $commands, bool $dryRun): void
    {
        $this->info($dryRun ? 'DRY RUN - Would dispatch:' : 'Dispatching jobs...');
        $this->newLine();

        $this->table(
            ['Old SKU', 'New SKU', 'Type'],
            \array_map(
                static fn(UpdateSkuCommand $cmd): array => [
                    $cmd->oldSku,
                    $cmd->newSku !== null ? $cmd->newSku->value : '(auto-generate)',
                    $cmd->type->value,
                ],
                $commands,
            ),
        );
    }

    /**
     * @throws ValidationFailedException
     * @throws InvalidSkuException
     */
    private static function parseMapping(string $mapping, SkuUpdateReason $reason): UpdateSkuCommand
    {
        $parts = \explode(':', $mapping, 2);

        if (\count($parts) !== 2) {
            throw new ValidationFailedException("'{$mapping}' - must be in old_sku:new_sku or old_sku:generate format");
        }

        [$oldSku, $newSkuOrGenerate] = $parts;

        if (\mb_trim($oldSku) === '') {
            throw new ValidationFailedException("'{$mapping}' - old SKU cannot be empty");
        }

        if (\mb_strtolower($newSkuOrGenerate) === 'generate') {
            return UpdateSkuCommand::generated($oldSku, $reason);
        }

        return UpdateSkuCommand::provided($oldSku, Sku::fromString($newSkuOrGenerate), $reason);
    }

    private static function invalidNewSkuMessage(string $mapping, InvalidSkuException $e): string
    {
        $ctx = $e->context();
        $detail = $ctx !== [] ? ' — ' . \json_encode($ctx) : '';

        return "'{$mapping}' - invalid new SKU: {$e->getMessage()}{$detail}";
    }
}
