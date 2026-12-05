<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ContactSubmission\ValueObjects;

use App\Domain\ContactSubmission\Enums\ProductSource;
use App\Domain\ContactSubmission\ValueObjects\SelectedProduct;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SelectedProduct::class)]
final class SelectedProductTest extends TestCase
{
    #[Test]
    public function it_creates_with_required_productId_only(): void
    {
        $productId = IntId::from(12345);
        $product = new SelectedProduct(productId: $productId);

        self::assertSame(12345, $product->productId->value);
        self::assertNull($product->sku);
        self::assertNull($product->title);
        self::assertNull($product->price);
        self::assertNull($product->url);
        self::assertNull($product->source);
        self::assertNull($product->manualUrl);
        self::assertNull($product->quantity);
    }

    #[Test]
    public function it_creates_with_productId_and_sku(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(12345),
            sku: 'ABC-123',
        );

        self::assertSame(12345, $product->productId->value);
        self::assertSame('ABC-123', $product->sku);
    }

    #[Test]
    public function it_creates_with_all_fields(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(67890),
            sku: 'PROD-456',
            title: 'Premium Walking Frame',
            price: Money::exclusive(149.99),
            url: 'https://alzproducts.co.uk/products/walking-frame',
            source: ProductSource::RecentlyViewed,
            manualUrl: 'https://manual.example.com/walking-frame.pdf',
            quantity: 2,
        );

        self::assertSame(67890, $product->productId->value);
        self::assertSame('PROD-456', $product->sku);
        self::assertSame('Premium Walking Frame', $product->title);
        self::assertSame(149.99, $product->price->toNet());
        self::assertSame('https://alzproducts.co.uk/products/walking-frame', $product->url);
        self::assertSame(ProductSource::RecentlyViewed, $product->source);
        self::assertSame('https://manual.example.com/walking-frame.pdf', $product->manualUrl);
        self::assertSame(2, $product->quantity);
    }

    #[Test]
    public function it_accepts_null_sku(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(12345),
            sku: null,
        );

        self::assertNull($product->sku);
    }

    #[Test]
    public function it_accepts_whitespace_sku(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(12345),
            sku: '   ',
        );

        self::assertSame('   ', $product->sku);
    }

    #[Test]
    public function it_accepts_null_quantity(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(12345),
            quantity: null,
        );

        self::assertNull($product->quantity);
    }

    #[Test]
    public function it_accepts_quantity_of_one(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(12345),
            quantity: 1,
        );

        self::assertSame(1, $product->quantity);
    }

    #[Test]
    public function it_accepts_quantity_of_999(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(12345),
            quantity: 999,
        );

        self::assertSame(999, $product->quantity);
    }

    #[Test]
    public function it_throws_for_quantity_of_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Quantity must be between 1 and 999');

        new SelectedProduct(
            productId: IntId::from(12345),
            quantity: 0,
        );
    }

    #[Test]
    public function it_throws_for_quantity_exceeding_999(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Quantity must be between 1 and 999');

        new SelectedProduct(
            productId: IntId::from(12345),
            quantity: 1000,
        );
    }

    #[Test]
    public function it_throws_for_negative_quantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Quantity must be between 1 and 999');

        new SelectedProduct(
            productId: IntId::from(12345),
            quantity: -1,
        );
    }
}
