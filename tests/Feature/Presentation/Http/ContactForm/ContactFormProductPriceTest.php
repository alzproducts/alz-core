<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\ContactForm;

use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Infrastructure\Ingest\ContactSubmission\Models\ContactSubmissionModel;
use App\Presentation\Http\ContactForm\DTOs\ProductSectionRequestDTO;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(ProductSectionRequestDTO::class)]
final class ContactFormProductPriceTest extends TestCase
{
    use DatabaseTransactions;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function pound_prefixed_price_returns_422_on_product_price(): void
    {
        $response = $this->postJson('/api/contact', $this->payloadWithPrice('£12.50'));

        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('validation_error', $response->json('error.type'));
        self::assertArrayHasKey('product.price', $response->json('error.errors'));
        self::assertSame(0, ContactSubmissionModel::query()->where('email', 'price.probe@example.com')->count());
    }

    #[Test]
    public function bare_decimal_price_is_accepted_and_stored(): void
    {
        $product = $this->submitAndFetchProduct('12.50');

        self::assertSame('12.5', $product['price']);
    }

    #[Test]
    public function null_price_is_accepted_and_stored_as_null(): void
    {
        $product = $this->submitAndFetchProduct(null);

        self::assertArrayHasKey('price', $product);
        self::assertNull($product['price']);
    }

    /**
     * @return array<string, mixed>
     */
    private function submitAndFetchProduct(?string $price): array
    {
        $id = $this->postJson('/api/contact', $this->payloadWithPrice($price))
            ->assertOk()
            ->json('id');
        self::assertIsString($id);

        $product = ContactSubmissionModel::query()->findOrFail($id)->product;
        self::assertIsArray($product);
        self::assertSame(4242, $product['product_id']);

        return $product;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadWithPrice(?string $price): array
    {
        return [
            'form' => [
                'name' => 'Price Probe',
                'email' => 'price.probe@example.com',
                'reason' => ContactReason::cases()[0]->label(),
                'message' => 'Asking about a product.',
            ],
            'consent' => ['marketing' => false, 'statistics' => false, 'preferences' => false, 'has_responded' => true],
            'context' => ['timestamp' => \now()->toIso8601String()],
            'product' => [
                'product_id' => 4242,
                'sku' => 'PRB-001',
                'title' => 'Probe product',
                'price' => $price,
                'url' => 'https://example.com/products/probe',
            ],
        ];
    }
}
