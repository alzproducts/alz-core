<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Auth\Middleware;

use App\Domain\Access\Enums\RoleTier;
use App\Infrastructure\Access\EloquentUserAccessRepository;
use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use App\Presentation\Http\Middleware\EnsureRoleTierMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesStaffUsers;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

/**
 * Every token here claims an approved admin, as one issued before the change would.
 */
#[CoversClass(ValidateSupabaseJwtMiddleware::class)]
#[CoversClass(EloquentUserAccessRepository::class)]
final class UserAccessFromDatabaseTest extends TestCase
{
    use CreatesStaffUsers;
    use DatabaseTransactions;
    use SendsRoleTokens;

    private const string APPROVAL_ROUTE = '/api/_test/approval-gated';

    private const string ADMIN_ROUTE = '/api/_test/admin-gated';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();

        $gate = [ValidateSupabaseJwtMiddleware::class, EnsureUserApprovedMiddleware::class];
        Route::get(self::APPROVAL_ROUTE, static fn(): array => ['reached' => true])->middleware($gate);
        Route::get(self::ADMIN_ROUTE, static fn(): array => ['reached' => true])
            ->middleware([...$gate, EnsureRoleTierMiddleware::using(RoleTier::AdminOnly)]);
    }

    #[Test]
    public function approval_is_read_from_the_database(): void
    {
        $userId = $this->createUser('admin', approved: true);
        $this->getAsUser($userId, self::APPROVAL_ROUTE)->assertOk();

        DB::table('public.profiles')->where('id', $userId)->update(['is_approved' => false]);

        $this->getAsUser($userId, self::APPROVAL_ROUTE)
            ->assertForbidden()
            ->assertJsonPath('error.message', 'Account pending approval.');
    }

    #[Test]
    public function role_is_read_from_the_database(): void
    {
        $userId = $this->createUser('admin', approved: true);
        $this->getAsUser($userId, self::ADMIN_ROUTE)->assertOk();

        DB::table('access.user_roles')->where('user_id', $userId)->update(['role_id' => $this->roleIdNamed('standard')]);

        $this->getAsUser($userId, self::ADMIN_ROUTE)
            ->assertForbidden()
            ->assertJsonPath('error.message', 'Insufficient role.');
    }

    #[Test]
    public function a_user_without_a_role_is_refused_a_role_gated_route(): void
    {
        $userId = $this->createUser('admin', approved: true);
        DB::table('access.user_roles')->where('user_id', $userId)->delete();

        $this->getAsUser($userId, self::ADMIN_ROUTE)
            ->assertForbidden()
            ->assertJsonPath('error.message', 'Insufficient role.');
    }

    #[Test]
    public function a_user_without_a_profile_is_not_approved(): void
    {
        $this->getAsUser((string) Str::uuid(), self::APPROVAL_ROUTE)
            ->assertForbidden()
            ->assertJsonPath('error.message', 'Account pending approval.');
    }

    private function getAsUser(string $userId, string $route): TestResponse
    {
        $token = $this->signRoleToken([
            'sub' => $userId,
            'app_metadata' => ['is_approved' => true, 'role_name' => 'admin'],
        ]);

        return $this->withToken($token)->getJson($route);
    }
}
