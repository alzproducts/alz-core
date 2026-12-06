<?php

declare(strict_types=1);

namespace App\Domain\Access\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class AuthenticatedUser
{
    public const string REQUEST_ATTRIBUTE = 'authenticated_user';

    /**
     * @param list<string>|null $departments
     */
    public function __construct(
        public string $id,
        public string $email,
        public bool $isApproved,
        public ?string $roleName = null,
        public ?array $departments = null,
    ) {
        Assert::uuid($id, 'User ID must be a valid UUID');
        Assert::email($email, 'User email must be valid');
    }

    public function hasBasicAuthorization(): bool
    {
        return $this->isApproved;
    }

    public function hasRole(string $role): bool
    {
        return $this->roleName === $role;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }
}
