<?php

declare(strict_types=1);

namespace Tests\Unit\Presentation\Http\Shopwired\DTOs;

use App\Presentation\Http\Shopwired\DTOs\SaleSettingsDTO;
use App\Presentation\Http\Shopwired\DTOs\UpdateProductPricesDTO;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SaleSettingsDTO::class)]
final class UpdateProductPricesDTOSaleDatesTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function acceptedSaleDates(): iterable
    {
        yield 'ATOM, as alz-core returns it' => ['2026-11-30T00:00:00+00:00', '2026-11-30'];
        yield 'Y-m-d' => ['2026-11-30', '2026-11-30'];
    }

    #[Test]
    #[DataProvider('acceptedSaleDates')]
    public function price_update_accepts_sale_dates_in_each_supported_format(string $input, string $expectedDay): void
    {
        $dto = UpdateProductPricesDTO::validateAndCreate(self::payload(['sale_start_date' => $input, 'sale_end_date' => $input]));

        self::assertSame($expectedDay, $dto->saleSettings?->saleStartDate?->format('Y-m-d'));
        self::assertSame($expectedDay, $dto->saleSettings?->saleEndDate?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function dateFields(): iterable
    {
        yield 'start date' => ['sale_start_date'];
        yield 'end date' => ['sale_end_date'];
    }

    #[Test]
    #[DataProvider('dateFields')]
    public function malformed_sale_date_is_a_validation_error_on_that_field(string $field): void
    {
        try {
            UpdateProductPricesDTO::validateAndCreate(self::payload([$field => 'not-a-date']));
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['sale_settings.' . $field], \array_keys($e->errors()));
        }
    }

    #[Test]
    public function a_camel_case_sale_ends_stock_is_ignored(): void
    {
        $dto = UpdateProductPricesDTO::validateAndCreate(self::payload(['saleEndsStock' => -5]));

        self::assertNotNull($dto->saleSettings);
        self::assertNull($dto->saleSettings->saleEndsStock);
    }

    /**
     * @param array<string, int|string> $saleSettings
     *
     * @return array<string, mixed>
     */
    private static function payload(array $saleSettings): array
    {
        return [
            'sku_updates' => [['sku' => 'SKU-1', 'sale_price' => 9.99]],
            'sale_settings' => [
                'sale_reason' => 'Clearance',
                'sale_comments' => null,
                'sale_start_date' => null,
                'sale_end_date' => null,
                'sale_ends_stock' => null,
                'removal_reason' => null,
                ...$saleSettings,
            ],
        ];
    }
}
