<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversNothing]
#[Group('repo-static')]
final class VerifyCloudComposerCacheTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const string CACHE_MOUNT = '--mount=type=cache,target=/tmp/composer-cache';

    private string $src;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->src = \sys_get_temp_dir() . '/cloud-composer-cache-' . \bin2hex(\random_bytes(6));
        \mkdir($this->src, 0o700);
        \copy(self::ROOT . '/Dockerfile', "{$this->src}/Dockerfile");
    }

    #[Override]
    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->src]))->mustRun();

        parent::tearDown();
    }

    #[Test]
    public function a_cloud_build_reads_the_seeded_composer_cache_and_changes_nothing_else(): void
    {
        $original = $this->dockerfile();

        $this->stage('true');

        $install = 'RUN ' . self::CACHE_MOUNT . ' COMPOSER_CACHE_DIR=/tmp/composer-cache composer install';
        $this->assertSame(1, \mb_substr_count($this->dockerfile(), $install));
        $this->assertSame($original, \str_replace($install, 'RUN composer install', $this->dockerfile()));
    }

    #[Test]
    public function a_local_build_keeps_the_production_dockerfile(): void
    {
        $original = $this->dockerfile();

        $this->stage('');

        $this->assertSame($original, $this->dockerfile());
    }

    // Railway refuses a cache mount without its own service id, so the mount must never reach the tracked file.
    #[Test]
    public function the_production_dockerfile_has_no_cache_mount(): void
    {
        $this->assertStringNotContainsString('type=cache', $this->dockerfile());
    }

    private function stage(string $remote): void
    {
        (new Process([self::ROOT . '/.agents/skills/verify/cloud-composer-cache', $this->src], null, ['CLAUDE_CODE_REMOTE' => $remote]))->mustRun();
    }

    private function dockerfile(): string
    {
        return (string) \file_get_contents("{$this->src}/Dockerfile");
    }
}
