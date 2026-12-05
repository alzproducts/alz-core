<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('repo-static')]
final class SupabaseMainPortCopiesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function copies(): iterable
    {
        yield 'bin/worktree-db' => ['bin/worktree-db', '/^MAIN_DB_PORT=(\d+)$/m', ['db']];
        yield 'bin/supabase-pair' => ['bin/supabase-pair', '/^MAIN_API_PORT=(\d+)\nMAIN_DB_PORT=(\d+)$/m', ['api', 'db']];
        yield 'bin/stack published-port refusal' => ['bin/stack', '/^\s+(\d+) \| (\d+)\) die 75 "pgsql is published on/m', ['api', 'db']];
        yield 'verify port refusal' => ['.agents/skills/verify/verify', '/^\s+(\d+) \| (\d+)\) refuse_flag 64/m', ['api', 'db']];
    }

    /**
     * @param list<string> $ports
     */
    #[Test]
    #[DataProvider('copies')]
    public function every_copy_names_the_developer_supabase_ports_from_env_example(string $path, string $pattern, array $ports): void
    {
        $this->assertSame(1, \preg_match_all($pattern, File::get(\base_path($path)), $matches), "{$path} must name the ports once");

        $expected = self::envExamplePorts();
        foreach ($ports as $index => $port) {
            $this->assertSame($expected[$port], $matches[$index + 1][0], "{$path} {$port} port");
        }
    }

    /**
     * @return array{api: string, db: string}
     */
    private static function envExamplePorts(): array
    {
        $env = File::get(\base_path('.env.example'));
        self::assertSame(1, \preg_match('/^DB_PORT=(\d+)$/m', $env, $db));
        self::assertSame(1, \preg_match('#^SUPABASE_URL=http://127\.0\.0\.1:(\d+)$#m', $env, $api));

        return ['api' => $api[1], 'db' => $db[1]];
    }
}
