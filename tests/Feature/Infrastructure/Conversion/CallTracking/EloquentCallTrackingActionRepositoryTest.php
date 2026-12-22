<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Conversion\CallTracking;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Conversion\CallTracking\Models\CallTrackingActionModel;
use App\Infrastructure\Conversion\CallTracking\Repositories\EloquentCallTrackingActionRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentCallTrackingActionRepository::class)]
final class EloquentCallTrackingActionRepositoryTest extends TestCase
{
    use DatabaseTransactions;

    private const string TRACKING_NUMBER = '+441632960777';

    private const string FIRST_CALL_TIME = '2026-05-01T10:15:00+00:00';

    private const string SECOND_CALL_TIME = '2026-05-02T14:05:00+00:00';

    private CallTrackingActionRepositoryInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->app->make(CallTrackingActionRepositoryInterface::class);
    }

    #[Test]
    public function reads_the_call_time_through_the_action_link(): void
    {
        $visitId = $this->insertVisit();
        $firstCallId = $this->insertCall(self::FIRST_CALL_TIME);
        $secondCallId = $this->insertCall(self::SECOND_CALL_TIME);
        $firstAction = $this->repository->create($visitId, $firstCallId, AdPlatform::Google);
        $secondAction = $this->repository->create($visitId, $secondCallId, AdPlatform::Bing);

        self::assertSame(self::FIRST_CALL_TIME, $this->callTimeOf($firstAction));
        self::assertSame(self::SECOND_CALL_TIME, $this->callTimeOf($secondAction));
    }

    #[Test]
    public function reads_no_call_time_for_an_action_without_a_linked_call(): void
    {
        $action = $this->repository->create(
            $this->insertVisit(),
            $this->insertCall(self::FIRST_CALL_TIME),
            AdPlatform::Google,
        );
        CallTrackingActionModel::query()->where('id', $action->value)->update(['call_tracking_call_id' => null]);

        self::assertNull($this->repository->findCallTime($action->value));
    }

    private function callTimeOf(Uuid $actionId): ?string
    {
        return $this->repository->findCallTime($actionId->value)?->format(DATE_ATOM);
    }

    private function insertVisit(): Uuid
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $id,
            'gclid' => 'CjwKCAjwTestGclid12345',
            'marketing_consent_granted' => true,
            'tracking_number_shown' => self::TRACKING_NUMBER,
            'ip_address' => '127.0.0.1',
            'created_at' => '2026-05-01T09:30:00+00:00',
        ]);

        return new Uuid($id);
    }

    private function insertCall(string $createdAt): Uuid
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_calls')->insert([
            'id' => $id,
            'call_sid' => 'CA' . \str_replace('-', '', $id),
            'tracking_number_dialled' => self::TRACKING_NUMBER,
            'caller_phone_number' => '+447911123456',
            'call_status' => 'initiated',
            'created_at' => $createdAt,
        ]);

        return new Uuid($id);
    }
}
