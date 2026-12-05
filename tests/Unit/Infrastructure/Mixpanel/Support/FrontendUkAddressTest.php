<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Mixpanel\Support;

use App\Infrastructure\Mixpanel\Support\FrontendUkAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(FrontendUkAddress::class)]
final class FrontendUkAddressTest extends TestCase
{
    #[Test]
    public function the_country_list_matches_the_frontend_is_uk_address_function(): void
    {
        self::assertSame(
            ['United Kingdom', 'Jersey', 'Isle of Man', 'Guernsey', 'Isle of Wight'],
            FrontendUkAddress::COUNTRIES,
        );
    }

    #[Test]
    public function a_crown_dependency_counts_as_a_uk_address(): void
    {
        self::assertTrue(FrontendUkAddress::isUkAddress('Jersey'));
    }

    #[Test]
    public function a_country_outside_the_list_is_not_a_uk_address(): void
    {
        self::assertFalse(FrontendUkAddress::isUkAddress('Ireland'));
    }
}
