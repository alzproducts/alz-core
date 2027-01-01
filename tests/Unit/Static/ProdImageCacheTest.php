<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\ProdImageCacheCheck;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class ProdImageCacheTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}> text replaced in the develop workflow, its replacement, violations
     */
    public static function developWorkflows(): iterable
    {
        yield 'as committed' => ['', '', []];
        yield 'another scope' => ['scope=prod-image', 'scope=other', ['pull requests read cache scope prod-image, the develop build writes other']];
        yield 'no cache written' => ['cache-to:', 'tags:', ['pull requests read cache scope prod-image, the develop build writes none']];
    }

    /**
     * @param list<string> $violations
     */
    #[Test]
    #[DataProvider('developWorkflows')]
    public function the_develop_build_fills_the_cache_pull_requests_read(string $search, string $replacement, array $violations): void
    {
        $read = TrackedFiles::reader(\dirname(__DIR__, 3));

        $this->assertSame($violations, ProdImageCacheCheck::violations(
            $read(ProdImageCacheCheck::PULL_REQUEST_WORKFLOW),
            \str_replace($search, $replacement, $read(ProdImageCacheCheck::DEVELOP_WORKFLOW)),
        ));
    }
}
