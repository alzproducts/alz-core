<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Ingest\ContactSubmission\Mappers;

use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\Enums\ProductSource;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SelectedProduct;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Ingest\ContactSubmission\Mappers\ContactSubmissionMapper;
use App\Infrastructure\Ingest\ContactSubmission\Models\ContactSubmissionModel;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ContactSubmissionMapper::class)]
final class ContactSubmissionMapperTest extends TestCase
{
    #[Test]
    public function product_is_stored_with_every_field(): void
    {
        $attributes = ContactSubmissionMapper::toModelAttributes(self::submission(new SelectedProduct(
            productId: IntId::from(54321),
            sku: 'PROD-789',
            title: 'Test Product',
            price: Money::exclusive(99.99),
            url: 'https://example.com/product',
            source: ProductSource::RecentlyOrdered,
            manualUrl: 'https://example.com/manual.pdf',
        ), quantity: 5));

        self::assertSame([
            'product_id' => 54321,
            'sku' => 'PROD-789',
            'title' => 'Test Product',
            'price' => '99.99',
            'url' => 'https://example.com/product',
            'source' => 'recently_ordered',
            'manual_url' => 'https://example.com/manual.pdf',
            'quantity' => 5,
        ], $attributes['product']);
    }

    #[Test]
    public function product_is_stored_with_null_optionals(): void
    {
        $attributes = ContactSubmissionMapper::toModelAttributes(self::submission(new SelectedProduct(IntId::from(11111))));

        self::assertSame([
            'product_id' => 11111,
            'sku' => null,
            'title' => null,
            'price' => null,
            'url' => null,
            'source' => null,
            'manual_url' => null,
            'quantity' => null,
        ], $attributes['product']);
    }

    #[Test]
    public function no_product_is_stored_as_null(): void
    {
        self::assertNull(ContactSubmissionMapper::toModelAttributes(self::submission(null))['product']);
    }

    #[Test]
    public function product_round_trips_through_the_model(): void
    {
        $original = new SelectedProduct(
            productId: IntId::from(88888),
            sku: 'ROUNDTRIP',
            title: 'Roundtrip Test',
            price: Money::exclusive(50.00),
            url: 'https://example.com/roundtrip',
            source: ProductSource::RecentlyViewed,
            manualUrl: 'https://example.com/roundtrip-manual.pdf',
        );

        $restoredSubmission = self::roundTrip(self::submission($original, quantity: 10));
        $restored = $restoredSubmission->product;

        self::assertNotNull($restored);
        self::assertSame(88888, $restored->productId->value);
        self::assertSame('ROUNDTRIP', $restored->sku);
        self::assertSame('Roundtrip Test', $restored->title);
        self::assertSame(50.0, $restored->price?->toNet());
        self::assertSame('https://example.com/roundtrip', $restored->url);
        self::assertSame(ProductSource::RecentlyViewed, $restored->source);
        self::assertSame('https://example.com/roundtrip-manual.pdf', $restored->manualUrl);
        self::assertSame(10, $restoredSubmission->form->quantity);
    }

    #[Test]
    public function quantity_without_a_product_survives_storage(): void
    {
        $submission = self::submission(null, quantity: 25);

        self::assertSame(25, ContactSubmissionMapper::toModelAttributes($submission)['quantity']);

        $restored = self::roundTrip($submission);

        self::assertNull($restored->product);
        self::assertSame(25, $restored->form->quantity);
    }

    #[Test]
    public function product_with_only_an_id_round_trips_through_the_model(): void
    {
        $restored = self::roundTrip(self::submission(new SelectedProduct(IntId::from(77777))))->product;

        self::assertNotNull($restored);
        self::assertSame(77777, $restored->productId->value);
        self::assertNull($restored->sku);
        self::assertNull($restored->price);
        self::assertNull($restored->source);
    }

    #[Test]
    public function stored_product_with_an_unknown_source_is_rejected(): void
    {
        $model = self::model(self::submission(null));
        $model->product = ['product_id' => 12345, 'source' => 'invalid_source'];

        $this->expectException(MalformedStoredDataException::class);

        ContactSubmissionMapper::fromModel($model);
    }

    private static function roundTrip(ContactSubmission $submission): ContactSubmission
    {
        return ContactSubmissionMapper::fromModel(self::model($submission));
    }

    private static function model(ContactSubmission $submission): ContactSubmissionModel
    {
        $model = new ContactSubmissionModel();
        $model->forceFill(ContactSubmissionMapper::toModelAttributes($submission));
        $model->created_at = new DateTimeImmutable('2026-01-02T03:04:05Z');

        return $model;
    }

    private static function submission(?SelectedProduct $product, ?int $quantity = null): ContactSubmission
    {
        return new ContactSubmission(
            form: new ContactFormData(
                name: 'Test User',
                email: 'test@example.com',
                reason: ContactReason::MyOrderDelivery,
                message: 'Hello',
                quantity: $quantity,
            ),
            consent: ConsentStatus::denied(),
            attribution: MarketingAttribution::empty(),
            context: new SubmissionContext(
                clientTimestamp: new DateTimeImmutable('2026-01-02T03:04:05Z'),
                ipAddress: '203.0.113.1',
            ),
            product: $product,
        );
    }
}
