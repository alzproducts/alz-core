<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checkout\Mappers;

use App\Application\Checkout\Commands\BasketSnapshotCommand;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Presentation\Http\Checkout\DTOs\BasketSnapshotRequestDTO;
use DateMalformedStringException;
use DateTimeImmutable;
use Illuminate\Http\Request;

final readonly class BasketSnapshotMapper
{
    /**
     * @throws MalformedStoredDataException When delivery_date bypassed DTO validation and is unparseable
     */
    public function toCommand(Request $request): BasketSnapshotCommand
    {
        $data = BasketSnapshotRequestDTO::from($request);

        return new BasketSnapshotCommand(
            ipAddress: $request->ip() ?? '0.0.0.0',
            userAgent: (string) $request->userAgent(),
            basketTotal: Money::inclusiveFromString($data->basketTotal),
            shippingMethodId: $data->shippingMethodId,
            deliveryDate: self::parseDeliveryDate($data->deliveryDate),
            giftNote: $data->giftNote,
            vatRelief: $data->vatRelief?->toDeclaration(),
        );
    }

    /**
     * @throws MalformedStoredDataException When the date string is not parseable
     */
    private static function parseDeliveryDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (DateMalformedStringException $e) {
            throw new MalformedStoredDataException(
                'BasketSnapshotRequest',
                'delivery_date must be a parseable date string',
                previous: $e,
            );
        }
    }
}
