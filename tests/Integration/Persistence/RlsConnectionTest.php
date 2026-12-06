<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

#[CoversNothing]
#[Group('integration')]
class RlsConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Context::flush();
    }

    #[Test]
    public function pgsql_rls_connection_throws_when_user_context_missing(): void
    {
        Context::flush();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('RLS user context not set');

        DB::connection('pgsql_rls')->select('SELECT 1 as value');
    }

    #[Test]
    public function pgsql_rls_connection_executes_queries_when_user_context_is_set(): void
    {
        Context::add('rls_user_id', 'test-user-uuid');

        $result = DB::connection('pgsql_rls')->select('SELECT 1 as value');

        $this->assertIsArray($result);
        $this->assertSame(1, $result[0]->value);
    }

    #[Test]
    public function pgsql_admin_connection_executes_without_user_context(): void
    {
        Context::flush();

        $result = DB::connection('pgsql_admin')->select('SELECT 1 as value');

        $this->assertIsArray($result);
        $this->assertSame(1, $result[0]->value);
    }

    #[Test]
    public function pgsql_admin_connection_sets_empty_jwt_claims(): void
    {
        DB::connection('pgsql_admin')->select('SELECT 1');

        $result = DB::connection('pgsql_admin')
            ->select("SELECT current_setting('request.jwt.claims', true) as claims");

        $this->assertSame('{}', $result[0]->claims);
    }
}
