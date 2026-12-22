<?php

declare(strict_types=1);

namespace App\Domain\Access\ValueObjects;

/**
 * What the database currently allows a user, as opposed to what their access token claimed when issued.
 */
final readonly class UserAccess
{
    public function __construct(
        public bool $isApproved,
        public ?string $roleName,
    ) {}

    public static function none(): self
    {
        return new self(isApproved: false, roleName: null);
    }
}
