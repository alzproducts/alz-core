<?php

declare(strict_types=1);

namespace App\Domain\CustomerService\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class Tag
{
    private function __construct(
        public string $name,
        public ?int $id = null,
    ) {
        Assert::notEmpty($name, 'Tag name cannot be empty');
    }

    public static function fromName(string $name): self
    {
        return new self(\mb_strtolower(\mb_trim($name)));
    }

    public static function withId(string $name, int $id): self
    {
        return new self(\mb_strtolower(\mb_trim($name)), $id);
    }
}
