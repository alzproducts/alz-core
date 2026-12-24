<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\Access;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Each change is made as alz-admin makes it: an approved admin writing through PostgREST.
 */
#[CoversNothing]
final class EndUserSessionsTest extends TestCase
{
    use CreatesStaffUsers;
    use DatabaseTransactions;

    private string $adminId;

    private string $userId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->adminId = $this->createUser('admin', approved: true);
        $this->userId = $this->createUser('manager', approved: true);

        foreach ([$this->adminId, $this->userId, $this->userId] as $sessionUserId) {
            DB::table('auth.sessions')->insert(['id' => (string) Str::uuid(), 'user_id' => $sessionUserId]);
        }
    }

    #[Test]
    public function losing_approval_ends_the_users_sessions(): void
    {
        $this->updateProfile(['is_approved' => false]);

        $this->assertOnlyTheUsersSessionsEnded();
    }

    #[Test]
    public function changing_a_role_ends_the_users_sessions(): void
    {
        $standardRoleId = $this->roleIdNamed('standard');

        $changed = $this->asUser($this->adminId, fn(): int => DB::table('access.user_roles')
            ->where('user_id', $this->userId)
            ->update(['role_id' => $standardRoleId]));

        self::assertSame(1, $changed);
        $this->assertOnlyTheUsersSessionsEnded();
    }

    #[Test]
    public function removing_a_role_ends_the_users_sessions(): void
    {
        $removed = $this->asUser($this->adminId, fn(): int => DB::table('access.user_roles')
            ->where('user_id', $this->userId)
            ->delete());

        self::assertSame(1, $removed);
        $this->assertOnlyTheUsersSessionsEnded();
    }

    #[Test]
    public function other_profile_changes_keep_sessions(): void
    {
        $this->updateProfile(['last_name' => 'Renamed', 'is_approved' => true]);

        self::assertSame(2, $this->sessionCount($this->userId));
    }

    #[Test]
    public function saving_the_same_role_keeps_sessions(): void
    {
        DB::table('access.user_roles')->where('user_id', $this->userId)->update(['role_id' => $this->roleIdNamed('manager')]);

        self::assertSame(2, $this->sessionCount($this->userId));
    }

    #[Test]
    public function a_first_approval_and_role_keep_sessions(): void
    {
        DB::table('access.user_roles')->where('user_id', $this->userId)->delete();
        DB::table('public.profiles')->where('id', $this->userId)->update(['is_approved' => false]);
        DB::table('auth.sessions')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->userId]);

        $this->updateProfile(['is_approved' => true]);
        DB::table('access.user_roles')->insert(['user_id' => $this->userId, 'role_id' => $this->roleIdNamed('guest')]);

        self::assertSame(1, $this->sessionCount($this->userId));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function apiRoles(): iterable
    {
        yield 'anon' => ['anon'];
        yield 'authenticated' => ['authenticated'];
        yield 'service_role' => ['service_role'];
    }

    #[Test]
    #[DataProvider('apiRoles')]
    public function only_the_database_can_end_sessions(string $role): void
    {
        $canExecute = DB::scalar("SELECT has_function_privilege(?, 'utils.end_user_sessions()', 'EXECUTE')", [$role]);

        self::assertFalse($canExecute);
    }

    /**
     * @param array<string, bool|string> $values
     */
    private function updateProfile(array $values): void
    {
        $updated = $this->asUser($this->adminId, fn(): int => DB::table('public.profiles')->where('id', $this->userId)->update($values));

        self::assertSame(1, $updated);
    }

    private function assertOnlyTheUsersSessionsEnded(): void
    {
        self::assertSame(0, $this->sessionCount($this->userId));
        self::assertSame(1, $this->sessionCount($this->adminId));
    }

    private function sessionCount(string $userId): int
    {
        return DB::table('auth.sessions')->where('user_id', $userId)->count();
    }
}
