<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Application\Contracts\Access\UserAccessRepositoryInterface;
use App\Domain\Access\ValueObjects\UserAccess;
use App\Domain\ValueObjects\Guid;

trait StubsUserAccess
{
    protected function stubUserAccess(UserAccess $access): void
    {
        $stub = new readonly class ($access) implements UserAccessRepositoryInterface {
            public function __construct(private UserAccess $access) {}

            public function accessForUser(Guid $userId): UserAccess
            {
                return $this->access;
            }
        };

        // intentional: extend(), not instance() — the deferred AuthServiceProvider would rebind over an instance.
        $this->app->extend(UserAccessRepositoryInterface::class, static fn(): UserAccessRepositoryInterface => $stub);
    }
}
