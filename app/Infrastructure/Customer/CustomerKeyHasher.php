<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer;

use App\Domain\Customer\ValueObjects\CustomerKeyIdentity;
use SensitiveParameter;

final readonly class CustomerKeyHasher
{
    private const string ALGORITHM = 'sha256';

    public function __construct(
        #[SensitiveParameter]
        private ?string $secret,
    ) {}

    public function isConfigured(): bool
    {
        return $this->secret !== null;
    }

    public function keyFor(CustomerKeyIdentity $identity): ?string
    {
        $text = $identity->text();

        return $this->secret !== null && $text !== null ? \hash_hmac(self::ALGORITHM, $text, $this->secret) : null;
    }
}
