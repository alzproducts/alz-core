<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

use App\Domain\Access\Enums\RoleTier;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;

enum FieldAccess
{
    case Unrestricted;
    case ExcludeAdminOnly;

    public static function forRoleName(?string $roleName): self
    {
        return RoleTier::AdminArea->includes($roleName) ? self::Unrestricted : self::ExcludeAdminOnly;
    }

    public function allows(ConfiguredFieldDefinition $definition): bool
    {
        return $this === self::Unrestricted || ! $definition->isAdminOnly();
    }
}
