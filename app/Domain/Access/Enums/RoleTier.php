<?php

declare(strict_types=1);

namespace App\Domain\Access\Enums;

enum RoleTier: string
{
    case Staff = 'staff';
    case AdminArea = 'admin_area';
    case AdminOnly = 'admin_only';

    public function includes(?string $roleName): bool
    {
        return Role::tryFrom($roleName ?? '')?->belongsTo($this) ?? false;
    }
}
