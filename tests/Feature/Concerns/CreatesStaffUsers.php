<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Domain\Access\Enums\Role;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CreatesStaffUsers
{
    /**
     * Runs the write as PostgREST would for the user: role `authenticated`, with their JWT claims.
     *
     * @template T
     *
     * @param Closure(): T $write
     *
     * @return T
     */
    protected function asUser(string $userId, Closure $write): mixed
    {
        $claims = ['sub' => $userId, 'role' => 'authenticated', 'aal' => 'aal2'];

        DB::select("SELECT set_config('request.jwt.claims', ?, true)", [\json_encode($claims, JSON_THROW_ON_ERROR)]);
        DB::statement('SET LOCAL ROLE authenticated');

        try {
            return DB::transaction($write);
        } finally {
            DB::statement('RESET ROLE');
        }
    }

    protected function createUser(string $role, bool $approved): string
    {
        $id = (string) Str::uuid();

        DB::table('auth.users')->insert([
            'id' => $id,
            'email' => "{$id}@example.test",
            'raw_user_meta_data' => \json_encode(['first_name' => 'Policy', 'last_name' => 'Test'], JSON_THROW_ON_ERROR),
        ]);
        // intentional: alz-admin's Supabase creates the profile on signup; the CI baseline has no such trigger.
        DB::table('public.profiles')->upsert(
            [['id' => $id, 'first_name' => 'Policy', 'last_name' => 'Test', 'is_approved' => $approved]],
            ['id'],
            ['is_approved'],
        );
        DB::table('access.user_roles')->insert(['user_id' => $id, 'role_id' => $this->roleIdNamed($role)]);

        return $id;
    }

    /**
     * Seeded by alz-admin's Supabase; the CI baseline starts with no roles.
     */
    protected function roleIdNamed(string $name): int
    {
        // intentional: every role, in one order, since parallel tests inserting them in different orders deadlock.
        DB::table('access.roles')->insertOrIgnore(\array_map(
            static fn(Role $role): array => ['id' => self::freshId(), 'name' => $role->value],
            Role::cases(),
        ));
        $id = DB::table('access.roles')->where('name', $name)->value('id');
        self::assertIsInt($id);

        return $id;
    }

    /**
     * An id given explicitly, since `authenticated` holds no USAGE on the id sequences:
     * these tests cover the policies, not the sequence grants.
     */
    protected static function freshId(): int
    {
        return \random_int(1_000_000_000, 2_000_000_000);
    }
}
