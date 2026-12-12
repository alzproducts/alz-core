<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use App\Infrastructure\Access\EloquentUserApiKeyRepository;
use App\Infrastructure\Persistence\Models\Access\UserApiKeyModel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\TestCase;

#[CoversNothing]
final class UserApiKeyModelAccessTest extends TestCase
{
    private const string APP_DIR = __DIR__ . '/../../../app';

    #[Test]
    public function only_the_repository_that_filters_by_owner_reads_user_api_keys(): void
    {
        $allowed = [
            (string) new ReflectionClass(UserApiKeyModel::class)->getFileName(),
            (string) new ReflectionClass(EloquentUserApiKeyRepository::class)->getFileName(),
        ];
        $users = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) \realpath(self::APP_DIR), RecursiveDirectoryIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->getExtension() === 'php' && ! \in_array($path, $allowed, true) && \str_contains((string) \file_get_contents($path), 'UserApiKeyModel')) {
                $users[] = $path;
            }
        }

        $this->assertSame([], $users, 'alz-core reads user_api_keys as a BYPASSRLS role, so only the owner filter protects it; go through EloquentUserApiKeyRepository.');
    }
}
