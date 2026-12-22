<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderContactDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SyncOrderDTO;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use DateTimeImmutable;
use Eris\Generator;
use Eris\Generators;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

/**
 * Orders and their parts, built from the plain values a property generates.
 *
 * @phpstan-type Contact array{string, string, string, string, string, string, string, string}
 */
final class GeneratedOrder
{
    /**
     * @param Contact|null $billing
     * @param Contact|null $delivery
     */
    public static function of(
        RawPaymentMethod $paymentMethod,
        ?array $billing = null,
        ?array $delivery = null,
        string $reference = '10042',
        string $createdAt = '2026-11-02 14:30:00',
        string $email = 'buyer@example.test',
        string $phone = '',
        string $shippingMethod = '',
        string $comments = '',
        string $transactionId = '',
    ): SyncOrderDTO {
        return new SyncOrderDTO(
            reference: $reference,
            createdAt: new DateTimeImmutable($createdAt . ' UTC'),
            paymentMethod: $paymentMethod,
            billing: $billing === null ? SyncOrderFixture::contact() : new OrderContactDTO(...$billing),
            billingEmail: $email,
            billingPhone: $phone,
            delivery: $delivery === null ? SyncOrderFixture::contact() : new OrderContactDTO(...$delivery),
            shippingMethod: $shippingMethod,
            shippingTotalNet: DecimalMoney::fromString('0'),
            shippingVatRate: null,
            comments: $comments,
            transactionId: $transactionId,
            lines: [SyncOrderFixture::line()],
        );
    }

    /**
     * @return Generator<mixed> name, company, line 1, line 2, line 3, city, postcode, country
     */
    public static function contact(): Generator
    {
        $text = Generators::string();

        return new ContactGenerator([
            self::textOf('Jo', 'Bloggs', 'Zoë', ' ', ' ', ':', ';'),
            Generators::oneOf(Generators::constant(''), self::textOf('Care Home', ' ', ':', ';', 'Ltd')),
            $text,
            $text,
            $text,
            $text,
            $text,
            $text,
        ]);
    }

    /**
     * @return Generator<mixed> five of the pieces in any order, joined, or any other text
     */
    public static function textOf(string ...$pieces): Generator
    {
        return Generators::oneOf(
            Generators::map(
                /** @param list<string> $chosen */
                static fn(array $chosen): string => \implode('', $chosen),
                Generators::vector(5, Generators::elements(\array_values($pieces))),
            ),
            Generators::string(),
        );
    }
}
