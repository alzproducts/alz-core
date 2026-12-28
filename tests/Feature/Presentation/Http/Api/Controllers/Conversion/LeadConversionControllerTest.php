<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers\Conversion;

use App\Domain\ContactSubmission\Enums\PotentialConversionSource;
use App\Presentation\Http\Api\Controllers\Conversion\LeadConversionController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\Feature\Infrastructure\Marketing\InsertsPotentialConversions;
use Tests\TestCase;

#[CoversClass(LeadConversionController::class)]
final class LeadConversionControllerTest extends TestCase
{
    use AuthenticatesAsApprovedUser;
    use DatabaseTransactions;
    use InsertsPotentialConversions;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    /**
     * @return iterable<string, array{PotentialConversionSource}>
     */
    public static function sources(): iterable
    {
        yield 'form' => [PotentialConversionSource::Form];
        yield 'call' => [PotentialConversionSource::Call];
    }

    #[Test]
    #[DataProvider('sources')]
    public function dismissed_lead_cannot_be_sent(PotentialConversionSource $source): void
    {
        $id = $this->insertLead($source, dismissed: true);

        $this->asApprovedUser()
            ->postJson('/api/conversions/lead', ['id' => $id, 'is_potential_quote' => true])
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'conflict');

        self::assertNull($this->viewRow($id)->lead_status);
        self::assertNull($this->viewRow($id)->is_potential_quote);
        Queue::assertNothingPushed();
    }

    #[Test]
    #[DataProvider('sources')]
    public function lead_that_is_not_dismissed_is_sent(PotentialConversionSource $source): void
    {
        $id = $this->insertLead($source);

        $this->asApprovedUser()
            ->postJson('/api/conversions/lead', ['id' => $id, 'is_potential_quote' => false])
            ->assertStatus(202);

        self::assertSame('pending', $this->viewRow($id)->lead_status);
        self::assertFalse($this->viewRow($id)->is_potential_quote);
        self::assertCount(1, Queue::pushedJobs());
    }

    private function viewRow(string $id): object
    {
        $row = DB::table('marketing.potential_conversions_view')->where('id', $id)->first();
        self::assertNotNull($row);

        return $row;
    }
}
