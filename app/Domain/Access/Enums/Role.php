<?php

declare(strict_types=1);

namespace App\Domain\Access\Enums;

enum Role: string
{
    case Guest = 'guest';
    case Standard = 'standard';
    case Manager = 'manager';
    case Admin = 'admin';

    public function belongsTo(RoleTier $tier): bool
    {
        return match ($tier) {
            RoleTier::Staff => match ($this) {
                self::Standard, self::Manager, self::Admin => true,
                self::Guest => false,
            },
            RoleTier::AdminArea => match ($this) {
                self::Manager, self::Admin => true,
                self::Standard, self::Guest => false,
            },
            RoleTier::AdminOnly => match ($this) {
                self::Admin => true,
                self::Manager, self::Standard, self::Guest => false,
            },
        };
    }
}
