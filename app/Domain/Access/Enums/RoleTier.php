<?php

declare(strict_types=1);

namespace App\Domain\Access\Enums;

/**
 * A named set of Roles allowed through a group of API routes.
 *
 * A tier is not a role: no JWT carries `role_name = 'staff'`.
 *
 * Tiers are alz-core's own, derived from what the Admin Dashboard's pages allowed and kept aligned by
 * review: not a shared matrix (a cross-repo contract with drift and deploy-order risk), and not the
 * frontend's path rules (page paths do not map onto API routes, and the server is the security
 * boundary). There is no admin-exclusive tier.
 */
enum RoleTier: string
{
    case Staff = 'staff';
    case AdminArea = 'admin_area';

    /**
     * Fails closed: a null, empty or unrecognised role name is never included.
     */
    public function includes(?string $roleName): bool
    {
        return Role::tryFrom($roleName ?? '')?->belongsTo($this) ?? false;
    }
}
