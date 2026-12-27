<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\ContactForm;

use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Infrastructure\Ingest\ContactSubmission\Models\ContactSubmissionModel;
use App\Presentation\Http\ContactForm\Mappers\ContactSubmissionMapper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ContactSubmissionMapper::class)]
final class ContactFormQuantityTest extends TestCase
{
    use DatabaseTransactions;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function quantity_without_a_product_is_stored(): void
    {
        $submission = $this->submit([]);

        self::assertNull($submission->product);
        self::assertSame(25, $submission->quantity);
    }

    #[Test]
    public function quantity_with_a_product_is_stored_on_the_submission_and_its_product(): void
    {
        $submission = $this->submit(['product' => ['product_id' => 4242, 'sku' => 'PRB-001']]);

        self::assertSame(25, $submission->quantity);
        self::assertSame(25, $submission->product['quantity'] ?? null);
    }

    /**
     * @param array<string, mixed> $sections
     */
    private function submit(array $sections): ContactSubmissionModel
    {
        $id = $this->postJson('/api/contact', [
            'form' => [
                'name' => 'Quantity Probe',
                'email' => 'quantity.probe@example.com',
                'reason' => ContactReason::QuotationRequest->label(),
                'message' => 'Please quote.',
                'quantity' => 25,
            ],
            'consent' => ['marketing' => false, 'statistics' => false, 'preferences' => false, 'has_responded' => true],
            'context' => ['timestamp' => \now()->toIso8601String()],
            ...$sections,
        ])->assertOk()->json('id');
        self::assertIsString($id);

        return ContactSubmissionModel::query()->findOrFail($id);
    }
}
