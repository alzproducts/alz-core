<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleSubmissionContext;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SaleSubmissionContext::class)]
final class SaleSubmissionContextTest extends TestCase
{
    #[Test]
    public function it_carries_the_sale_settings_and_removal_reason(): void
    {
        $endDate = new DateTimeImmutable('2026-12-31');

        $context = SaleSubmissionContext::fromSaleSettings(
            new SaleSettings(saleReason: 'Clearance', saleEndDate: $endDate, saleEndsStock: 4),
            SaleRemovalReason::EndDateReached,
        );

        self::assertSame(SaleRemovalReason::EndDateReached, $context->removalReason);
        self::assertSame('Clearance', $context->saleReason);
        self::assertSame($endDate, $context->saleEndDate);
        self::assertSame(4, $context->saleEndsStock);
    }

    #[Test]
    public function it_drops_an_empty_sale_reason_to_null(): void
    {
        $context = SaleSubmissionContext::fromSaleSettings(
            new SaleSettings(saleReason: ''),
            SaleRemovalReason::Manual,
        );

        self::assertNull($context->saleReason);
    }
}
