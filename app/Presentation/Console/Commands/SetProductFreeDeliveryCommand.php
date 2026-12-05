<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Shopwired\UseCases\DispatchProductFreeDeliveryJobsUseCase;
use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;
use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use Illuminate\Console\Command;
use ValueError;

final class SetProductFreeDeliveryCommand extends Command
{
    protected $signature = 'shopwired:set-free-delivery
                            {identifiers* : SKUs, or all-digit ShopWired product IDs, to update}
                            {--type=Standard : Free delivery type (Standard, Express, None)}
                            {--dry-run : Show what would be dispatched without dispatching}';

    protected $description = 'Set free delivery type on ShopWired products';

    public function handle(DispatchProductFreeDeliveryJobsUseCase $dispatchUseCase): int
    {
        /** @var list<string> $identifiers */
        $identifiers = $this->argument('identifiers');
        if ($identifiers === []) {
            $this->error('At least one identifier is required');
            return self::FAILURE;
        }

        try {
            $type = FreeDeliveryType::fromString($this->typeOption());
        } catch (ValueError) {
            $this->displayInvalidTypeError();
            return self::FAILURE;
        }

        return $this->buildAndExecute($dispatchUseCase, $identifiers, $type);
    }

    private function displayInvalidTypeError(): void
    {
        $this->error('Invalid type: ' . $this->typeOption());
        $this->line('Valid types: ' . \implode(', ', \array_column(FreeDeliveryType::cases(), 'value')));
    }

    private function typeOption(): string
    {
        $type = $this->option('type');

        return \is_string($type) ? $type : '';
    }

    /**
     * @param list<string> $identifiers
     */
    private function buildAndExecute(DispatchProductFreeDeliveryJobsUseCase $dispatchUseCase, array $identifiers, FreeDeliveryType $type): int
    {
        $commands = \array_map(
            static fn(string $id): SetFreeDeliveryCommand => self::commandForProductIdOrSku($id, $type),
            $identifiers,
        );

        return $this->executeOrDryRun($dispatchUseCase, $commands, $type);
    }

    /**
     * @param list<SetFreeDeliveryCommand> $commands
     */
    private function executeOrDryRun(DispatchProductFreeDeliveryJobsUseCase $dispatchUseCase, array $commands, FreeDeliveryType $type): int
    {
        $dryRun = $this->option('dry-run') === true;
        $this->info($dryRun ? 'DRY RUN - Would dispatch:' : 'Dispatching jobs...');
        $this->newLine();
        $this->table(['Items', 'Type'], [[\count($commands), $type->value]]);

        if ($dryRun) {
            $this->newLine();
            $this->warn('No jobs dispatched (dry run). Remove --dry-run to execute.');

            return self::SUCCESS;
        }

        $dispatchUseCase->execute($commands);
        $this->newLine();
        $this->info('✓ ' . \count($commands) . ' job(s) dispatched.');
        $this->line('  Monitor progress: php artisan horizon');

        return self::SUCCESS;
    }

    private static function commandForProductIdOrSku(string $identifier, FreeDeliveryType $type): SetFreeDeliveryCommand
    {
        $productIdOrSku = self::isProductId($identifier) ? (int) $identifier : $identifier;

        return new SetFreeDeliveryCommand($productIdOrSku, $type);
    }

    private static function isProductId(string $identifier): bool
    {
        return \ctype_digit($identifier);
    }
}
