<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use App\Application\Auth\TestUserPersonaResolver;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(TestUserPersonaResolver::class)]
#[Group('repo-static')]
final class PersonaEmailFillTest extends TestCase
{
    #[Test]
    public function a_bypass_persona_with_a_blank_email_primary_cannot_resolve(): void
    {
        $personas = require \base_path('config/local-development.php');
        self::assertIsArray($personas);
        $configured = $personas['test_user_personas'];
        self::assertIsArray($configured);
        self::assertSame(\count($configured), \mb_substr_count(File::get(\base_path('config/local-development.php')), "'email' => env('EMAIL_PRIMARY'),"));

        $blank = \array_map(static fn(array $persona): array => ['email' => '', ...\array_diff_key($persona, ['email' => true])], $configured);

        $this->expectException(RuntimeException::class);
        TestUserPersonaResolver::fromConfigValue($blank)->resolve('dev@alzadmin.test');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fillers(): iterable
    {
        yield 'bin/stack up' => ['bin/stack', 'env_file_sets "$ENV_FILE" EMAIL_PRIMARY || echo "EMAIL_PRIMARY=\''];
        yield 'verify up' => ['.agents/skills/verify/verify', 'env_file_sets "$env_file" EMAIL_PRIMARY || echo "EMAIL_PRIMARY=\''];
    }

    #[Test]
    #[DataProvider('fillers')]
    public function every_bypass_stack_fills_a_blank_email_primary_so_personas_resolve(string $path, string $fill): void
    {
        self::assertStringContainsString($fill, File::get(\base_path($path)));
    }
}
