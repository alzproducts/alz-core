<?php

declare(strict_types=1);

namespace App\Domain\Access\ValueObjects;

use JsonSerializable;
use Override;
use SensitiveParameter;
use Webmozart\Assert\Assert;

final readonly class ApiKeyToken implements JsonSerializable
{
    public function __construct(
        #[SensitiveParameter]
        public string $value,
    ) {
        Assert::notEmpty($value, 'API key token must not be empty');
    }

    public function masked(): string
    {
        if (\mb_strlen($this->value) <= 8) {
            return \str_repeat('*', \mb_strlen($this->value));
        }

        return \mb_substr($this->value, 0, 4) . '...' . \mb_substr($this->value, -4);
    }

    #[Override]
    public function jsonSerialize(): string
    {
        return $this->masked();
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => $this->masked()];
    }
}
