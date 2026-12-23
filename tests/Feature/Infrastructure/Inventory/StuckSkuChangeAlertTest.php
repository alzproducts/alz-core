<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Inventory;

use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Application\Inventory\UseCases\AlertStuckSkuChangesUseCase;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Infrastructure\Operations\Repositories\EloquentSkuChangeRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[CoversClass(AlertStuckSkuChangesUseCase::class)]
#[CoversClass(EloquentSkuChangeRepository::class)]
final class StuckSkuChangeAlertTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'operations.sku_changes';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::table(self::TABLE)->delete();
        Event::fake([ManagerAlertEvent::class]);
    }

    #[Test]
    #[TestWith([SkuChangeStatus::Started])]
    #[TestWith([SkuChangeStatus::LinnworksRenamed])]
    public function alerts_managers_about_a_stuck_sku_change(SkuChangeStatus $status): void
    {
        $id = self::insertChange(['status' => $status->value]);

        $this->runCheck();

        Event::assertDispatchedTimes(ManagerAlertEvent::class, 1);
        Event::assertDispatched(
            ManagerAlertEvent::class,
            static fn(ManagerAlertEvent $event): bool => $event->context['old_sku'] === 'STUCK-OLD'
                && $event->context['new_sku'] === 'STUCK-NEW',
        );
        self::assertSame(SkuChangeStatus::Stuck->value, DB::table(self::TABLE)->where('id', $id)->value('status'));
    }

    #[Test]
    public function alerts_once_per_stuck_sku_change(): void
    {
        self::insertChange(['status' => SkuChangeStatus::LinnworksRenamed->value]);

        $this->runCheck();
        $this->runCheck();

        Event::assertDispatchedTimes(ManagerAlertEvent::class, 1);
    }

    #[Test]
    public function ignores_sku_changes_from_before_statuses(): void
    {
        self::insertChange([]);
        self::insertChange(['error_message' => 'ShopWired failed + compensation failed: timeout']);

        $this->runCheck();

        Event::assertNotDispatched(ManagerAlertEvent::class);
    }

    #[Test]
    public function ignores_a_recent_change_and_a_finished_one(): void
    {
        self::insertChange(['status' => SkuChangeStatus::Started->value, 'created_at' => CarbonImmutable::now()->subMinutes(5)]);
        self::insertChange(['status' => SkuChangeStatus::Undone->value]);

        $this->runCheck();

        Event::assertNotDispatched(ManagerAlertEvent::class);
    }

    private function runCheck(): void
    {
        $this->app->make(AlertStuckSkuChangesUseCase::class)->execute();
    }

    /**
     * @param array<string, mixed> $columns
     */
    private static function insertChange(array $columns): string
    {
        $id = Str::uuid()->toString();
        DB::table(self::TABLE)->insert([
            'id' => $id,
            'old_sku' => 'STUCK-OLD',
            'new_sku' => 'STUCK-NEW',
            'reason' => 'other',
            'created_at' => CarbonImmutable::now()->subHour(),
            ...$columns,
        ]);

        return $id;
    }
}
