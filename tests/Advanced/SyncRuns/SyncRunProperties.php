<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSettingsInterface;
use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOAuthClientInterface;
use App\Application\Contracts\QuickBooks\QuickBooksRealmInterface;
use App\Application\QuickBooks\Mappings\DTOs\ResolvedMappingRefsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\DocumentRunLabelsDTO;
use App\Application\QuickBooks\OrderSync\Enums\MappingKey;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Contracts\Queue\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: a sync run ends once, when its last job ends, with each order counted once at its final outcome.
 * Leaves out the worker deaths that meet the known bugs whose issues KnownBugs names.
 *
 * Checks neither of two things that nothing written decides: whether the orders of a job that died, or whose token QuickBooks
 * rejected, are counted; and what becomes of a run whose request process dies before it queues the first job.
 *
 * @phpstan-import-type StepParts from RunHistory
 */
#[CoversNothing]
final class SyncRunProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function a_sync_run_ends_once_with_its_last_job_and_counts_each_order_once(): void
    {
        $this->property(self::ruleHolds($this->stubs()), new RunHistory());
    }

    /**
     * @return Closure(list<StepParts>): void
     */
    private static function ruleHolds(SyncRunStubs $stubs): Closure
    {
        return static function (array $steps) use ($stubs): void {
            $world = new SyncRunWorld($stubs);
            $world->play(RunStep::listOf($steps));

            self::assertNull($world->broken, (string) $world->broken);
        };
    }

    private function stubs(): SyncRunStubs
    {
        return new SyncRunStubs(
            self::createConfiguredStub(OrderSyncSettingsInterface::class, [
                'backfillFloor' => new DateTimeImmutable('2026-01-01'),
                'runLabels' => DocumentRunLabelsDTO::none(),
            ]),
            self::createConfiguredStub(QuickBooksRealmInterface::class, ['realmId' => '9130000000000001']),
            self::createConfiguredStub(QuickBooksMappingRepositoryInterface::class, [
                'unresolvedKeys' => [],
                'resolvedRefs' => new ResolvedMappingRefsDTO(\array_fill_keys(\array_column(MappingKey::cases(), 'value'), 'ref-1')),
            ]),
            self::createStub(QuickBooksOAuthClientInterface::class),
            self::createStub(LockManagerInterface::class),
            self::createConfiguredStub(Factory::class, ['connection' => self::createStub(Queue::class)]),
        );
    }
}
