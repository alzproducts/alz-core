<?php

declare(strict_types=1);

namespace Tests\Advanced\Catalog;

use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use DateTimeImmutable;
use DateTimeZone;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class SaleDateProperties extends AbstractPropertyTestCase
{
    private const int YEAR_2000 = 946_771_200;

    private const int YEAR_2060 = 2_840_140_800;

    #[Test]
    public function a_sale_date_from_any_time_zone_comes_back_from_shopwired_as_the_same_day(): void
    {
        $this->property(
            static function (int $timestamp, string $zone): void {
                $date = new DateTimeImmutable("@{$timestamp}")->setTimezone(new DateTimeZone($zone));

                $stored = SaleSettings::toCustomFieldsArray(new SaleSettings('Sale', saleEndDate: $date), $date);
                $read = SaleSettings::fromRawCustomFields($stored);

                self::assertSame($date->format('Y-m-d'), $read?->saleEndDate?->format('Y-m-d'));
                self::assertSame($date->format('Y-m-d'), $read->saleStartDate?->format('Y-m-d'));
            },
            WholeNumber::between(self::YEAR_2000, self::YEAR_2060),
            Generators::elements(DateTimeZone::listIdentifiers()),
        );
    }

    #[Test]
    public function a_stored_sale_date_is_midnight_in_london(): void
    {
        $this->property(
            static function (int $timestamp, string $zone): void {
                $date = new DateTimeImmutable("@{$timestamp}")->setTimezone(new DateTimeZone($zone));

                $stored = SaleSettings::toShopwiredDate($date);
                $london = new DateTimeImmutable("@{$stored}")->setTimezone(new DateTimeZone('Europe/London'));

                self::assertSame('00:00:00', $london->format('H:i:s'));
            },
            WholeNumber::between(self::YEAR_2000, self::YEAR_2060),
            Generators::elements(DateTimeZone::listIdentifiers()),
        );
    }
}
