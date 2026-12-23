<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands\Dev;

use App\DevTools\Catalog\LocalSeedTarget;
use App\DevTools\Catalog\ProductList\ProductListSnapshotService;
use App\DevTools\Catalog\ProductList\SnapshotComparator;
use App\DevTools\Catalog\ProductList\SnapshotStore;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;
use ReflectionException;
use RuntimeException;

final class ProductsListSnapshotCommand extends Command
{
    protected $signature = 'dev:products-list-snapshot
        {--out= : Capture label; files go to tmp/cor-258/<label>/}
        {--compare= : Label of an earlier capture to diff the new capture against}';

    protected $description = 'Capture the products list and its sibling readers for a field-level parity check';

    /**
     * @throws DatabaseExceptionInterface
     */
    public function handle(ProductListSnapshotService $snapshot, SnapshotComparator $comparator, SnapshotStore $store): int
    {
        $label = $this->option('out');

        if (! \is_string($label) || $label === '') {
            $this->error('Pass --out=<label> to name the capture.');

            return self::FAILURE;
        }

        $refusal = LocalSeedTarget::refusal();

        if ($refusal !== null) {
            return $this->refuse($refusal);
        }

        return $this->capture($snapshot, $comparator, $store, $label);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    private function capture(ProductListSnapshotService $snapshot, SnapshotComparator $comparator, SnapshotStore $store, string $label): int
    {
        try {
            $names = $snapshot->capture($label);
            $this->info('Captured ' . \count($names) . ' files into ' . $store->directory($label) . ': ' . \implode(', ', $names));

            return $this->compare($comparator, $label);
        } catch (RuntimeException|JsonException|ReflectionException|InvalidArgumentException $e) {
            $this->error($e->getMessage());
            $this->line('  Check: the local database is up and seeded, and the bypass secret and test email are set.');

            return self::FAILURE;
        }
    }

    private function refuse(string $refusal): int
    {
        $this->error($refusal);
        $this->line('  Check: APP_ENV=local, a loopback DB host and the dev:seed-fake seed.');

        return self::FAILURE;
    }

    /**
     * @throws RuntimeException
     * @throws JsonException
     */
    private function compare(SnapshotComparator $comparator, string $label): int
    {
        $reference = $this->option('compare');

        if (! \is_string($reference) || $reference === '') {
            return self::SUCCESS;
        }

        $differences = $comparator->compare($reference, $label);
        \array_map($this->line(...), $differences);

        if ($differences === []) {
            $this->info("No differences between {$reference} and {$label}.");

            return self::SUCCESS;
        }

        $this->error(\count($differences) . " differences between {$reference} and {$label}.");

        return self::FAILURE;
    }
}
