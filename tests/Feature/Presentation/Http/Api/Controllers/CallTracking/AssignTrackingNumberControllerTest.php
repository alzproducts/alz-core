<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers\CallTracking;

use App\Infrastructure\Conversion\CallTracking\Models\CallTrackingNumberModel;
use App\Infrastructure\Conversion\CallTracking\Models\CallTrackingVisitModel;
use App\Presentation\Http\Api\Controllers\CallTracking\AssignTrackingNumberController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(AssignTrackingNumberController::class)]
final class AssignTrackingNumberControllerTest extends TestCase
{
    private const string DEFAULT_NUMBER = '+441234567000';

    private const string POOL_NUMBER_A = '+441234567001';

    private const string POOL_NUMBER_B = '+441234567002';

    /** @var list<string> */
    private array $seededNumberIds = [];

    /** @var list<string> */
    private array $createdVisitIds = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config(['call-tracking.default_business_phone_number' => self::DEFAULT_NUMBER]);

        DB::table('customer_service.call_tracking_visits')->delete();
        DB::table('customer_service.call_tracking_numbers')->delete();
        DB::table('customer_service.call_tracking_rotation_counter')->where('id', 1)->update(['counter' => 0]);
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->createdVisitIds !== []) {
            CallTrackingVisitModel::query()->whereIn('id', $this->createdVisitIds)->delete();
        }

        if ($this->seededNumberIds !== []) {
            CallTrackingNumberModel::query()->whereIn('id', $this->seededNumberIds)->delete();
        }

        parent::tearDown();
    }

    #[Test]
    public function consented_request_with_active_pool_returns_pool_number_and_visit_id(): void
    {
        $this->seedPool([self::POOL_NUMBER_A, self::POOL_NUMBER_B]);

        $response = $this->postJson('/api/display-number', [
            'marketing_consent_granted' => true,
            'gclid' => 'CjwKany-fresh-click',
        ]);

        $response->assertStatus(Response::HTTP_OK);

        $payload = $response->json();
        self::assertIsArray($payload);
        self::assertContains($payload['phone_number'], [self::POOL_NUMBER_A, self::POOL_NUMBER_B]);
        self::assertNotNull($payload['call_visit_id']);

        $this->createdVisitIds[] = $payload['call_visit_id'];

        $visit = CallTrackingVisitModel::query()->find($payload['call_visit_id']);
        self::assertNotNull($visit);
        self::assertSame('CjwKany-fresh-click', $visit->gclid);
        self::assertSame($payload['phone_number'], $visit->tracking_number_shown);
    }

    #[Test]
    public function a_returning_click_id_keeps_its_visit_and_records_when_it_was_last_seen(): void
    {
        $this->seedPool([self::POOL_NUMBER_A, self::POOL_NUMBER_B]);
        $firstSeen = CarbonImmutable::now()->subHours(5)->subMinutes(30);
        $visitId = $this->insertVisit('CjwK-returning', self::POOL_NUMBER_B, $firstSeen);
        $requestedAt = CarbonImmutable::now();

        $this->requestNumber('CjwK-returning')
            ->assertJson(['phone_number' => self::POOL_NUMBER_B, 'call_visit_id' => $visitId]);

        $visit = CallTrackingVisitModel::query()->findOrFail($visitId);
        self::assertEqualsWithDelta($requestedAt->getTimestamp(), $visit->last_seen_at?->getTimestamp(), 5);
        self::assertSame($firstSeen->getTimestamp(), $visit->created_at->getTimestamp());
    }

    #[Test]
    public function a_visit_reused_within_the_window_is_reused_again_past_its_first_window(): void
    {
        $this->seedPool([self::POOL_NUMBER_A, self::POOL_NUMBER_B]);
        $now = CarbonImmutable::now();
        $visitId = $this->insertVisit('CjwK-returning', self::POOL_NUMBER_B, $now->subHours(11), lastSeenAt: $now->subHours(5));

        $this->requestNumber('CjwK-returning')->assertJson(['call_visit_id' => $visitId]);
    }

    #[Test]
    public function a_new_visitor_gets_the_number_no_live_visit_holds(): void
    {
        $this->seedPool([self::POOL_NUMBER_A, self::POOL_NUMBER_B]);
        $now = CarbonImmutable::now();
        $this->insertVisit('CjwK-live', self::POOL_NUMBER_B, $now->subHours(8), lastSeenAt: $now->subHour());
        $this->insertVisit('CjwK-expired', self::POOL_NUMBER_A, $now->subHours(8));

        $response = $this->requestNumber('CjwK-new');

        $response->assertJson(['phone_number' => self::POOL_NUMBER_A]);
        $this->createdVisitIds[] = $response->json('call_visit_id');
    }

    #[Test]
    public function consent_denied_returns_default_number_and_null_visit_id(): void
    {
        $this->seedPool([self::POOL_NUMBER_A]);

        $response = $this->postJson('/api/display-number', [
            'marketing_consent_granted' => false,
            'gclid' => 'CjwKany-ignored',
        ]);

        $response->assertStatus(Response::HTTP_OK);
        $response->assertJson([
            'phone_number' => self::DEFAULT_NUMBER,
            'call_visit_id' => null,
        ]);
    }

    #[Test]
    public function missing_marketing_consent_granted_returns_422(): void
    {
        $response = $this->postJson('/api/display-number', [
            'gclid' => 'CjwKany',
        ]);

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** @return TestResponse<Response> */
    private function requestNumber(string $gclid): TestResponse
    {
        return $this->postJson('/api/display-number', ['marketing_consent_granted' => true, 'gclid' => $gclid])
            ->assertStatus(Response::HTTP_OK);
    }

    private function insertVisit(
        string $gclid,
        string $phoneNumber,
        CarbonImmutable $createdAt,
        ?CarbonImmutable $lastSeenAt = null,
    ): string {
        $id = Str::uuid()->toString();
        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $id,
            'gclid' => $gclid,
            'marketing_consent_granted' => true,
            'tracking_number_shown' => $phoneNumber,
            'ip_address' => '127.0.0.1',
            'created_at' => $createdAt->toIso8601String(),
            'last_seen_at' => $lastSeenAt?->toIso8601String(),
        ]);
        $this->createdVisitIds[] = $id;

        return $id;
    }

    /**
     * @param list<string> $phoneNumbers
     */
    private function seedPool(array $phoneNumbers): void
    {
        $sortOrder = 0;
        foreach ($phoneNumbers as $phoneNumber) {
            $model = new CallTrackingNumberModel();
            $model->phone_number = $phoneNumber;
            $model->active = true;
            $model->sort_order = $sortOrder++;
            $model->save();
            $this->seededNumberIds[] = $model->id;
        }
    }
}
