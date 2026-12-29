<?php

declare(strict_types=1);

namespace App\Application\Checkout\Services;

use App\Application\Checkout\DTOs\LoggedBasketDTO;
use App\Application\Checkout\DTOs\LostBasketDetailsDTO;
use App\Application\Checkout\DTOs\OrderCheckoutRecordDTO;
use App\Application\Checkout\DTOs\VatReliefDeclarationDTO;
use App\Application\Checkout\Enums\LostBasketDetailsStatus;
use DateTimeImmutable;

/**
 * Decides which logged checkout details an order lacks and which of them are safe to apply unattended.
 */
final readonly class LostBasketDetailsService
{
    private const string GIFT_COMMENT = 'gift';

    private const string VAT_RELIEF_COMMENT = 'vat relief';

    /** How ShopWired writes a nominated day into the comments, leaving the delivery date field empty. */
    private const string NOMINATED_DAY_COMMENT = '/Delivery Date:\s*(\d{2})-(\d{2})-(\d{4})(?!\d)/i';

    public function resolve(OrderCheckoutRecordDTO $order): LostBasketDetailsDTO
    {
        $nominatedDay = $order->hasDeliveryDate ? null : self::nominatedDay($order->comments);

        if ($order->basket === null) {
            return new LostBasketDetailsDTO(LostBasketDetailsStatus::None, deliveryDate: $nominatedDay);
        }

        $details = self::fromBasket($order, $order->basket, $nominatedDay);

        return $order->basket->fitsAnotherOrder ? self::fromSharedBasket($details, $nominatedDay) : $details;
    }

    private static function fromSharedBasket(LostBasketDetailsDTO $details, ?DateTimeImmutable $nominatedDay): LostBasketDetailsDTO
    {
        $lacksDate = $nominatedDay === null && $details->deliveryDate !== null;
        $lacksDetail = $details->giftNote !== null || $details->vatReliefName !== null || $lacksDate;

        return new LostBasketDetailsDTO(
            status: $lacksDetail ? LostBasketDetailsStatus::Unsure : LostBasketDetailsStatus::None,
            deliveryDate: $nominatedDay,
        );
    }

    private static function fromBasket(
        OrderCheckoutRecordDTO $order,
        LoggedBasketDTO $basket,
        ?DateTimeImmutable $nominatedDay,
    ): LostBasketDetailsDTO {
        $giftNote = self::mentions($order->comments, self::GIFT_COMMENT) ? null : self::filled($basket->giftNote);
        $vatReliefName = self::mentions($order->comments, self::VAT_RELIEF_COMMENT) ? null : self::completedFormName($basket->vatRelief);
        $basketDate = $order->hasDeliveryDate ? null : $basket->deliveryDate;
        $basketHasLostDetail = $giftNote !== null || $vatReliefName !== null || $basketDate !== null;

        return new LostBasketDetailsDTO(
            status: $basketHasLostDetail ? LostBasketDetailsStatus::Found : LostBasketDetailsStatus::None,
            giftNote: $giftNote,
            deliveryDate: $nominatedDay ?? $basketDate,
            vatReliefName: $vatReliefName,
        );
    }

    private static function mentions(string $comments, string $detail): bool
    {
        return \mb_stripos($comments, $detail) !== false;
    }

    private static function completedFormName(VatReliefDeclarationDTO $form): ?string
    {
        // intentional: eligible is also true for an untouched form, so it never shows the form was completed.
        return $form->eligible === true && self::filled($form->condition) !== null ? self::filled($form->name) : null;
    }

    private static function filled(?string $value): ?string
    {
        $trimmed = \mb_trim($value ?? '');

        return $trimmed === '' ? null : $trimmed;
    }

    private static function nominatedDay(string $comments): ?DateTimeImmutable
    {
        if (\preg_match(self::NOMINATED_DAY_COMMENT, $comments, $parts) !== 1) {
            return null;
        }

        [, $day, $month, $year] = $parts;

        if (!\checkdate((int) $month, (int) $day, (int) $year)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', "{$year}-{$month}-{$day}");

        return $date === false ? null : $date;
    }
}
