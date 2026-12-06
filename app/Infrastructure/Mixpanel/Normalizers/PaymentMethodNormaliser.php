<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\Normalizers;

final class PaymentMethodNormaliser
{
    /**
     * @var array<string, string>
     */
    private const array LABELS = [
        'paypal' => 'PayPal',
    ];

    public static function normalise(string $paymentMethod): string
    {
        return self::LABELS[$paymentMethod] ?? $paymentMethod;
    }
}
