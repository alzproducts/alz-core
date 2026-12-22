<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\LinearIdCommentCheck;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class LinearIdCommentTest extends TestCase
{
    #[Test]
    public function no_tracked_code_comment_holds_a_linear_issue_id(): void
    {
        $root = \base_path();

        $this->assertSame([], LinearIdCommentCheck::violations(TrackedFiles::list($root), TrackedFiles::reader($root)));
    }

    #[Test]
    public function every_php_comment_form_is_reported_with_file_line_and_id(): void
    {
        $files = [
            'app/Planted.php' => <<<'PHP'
                <?php
                $a = 1; // slash COR-123
                $b = 2; # hash COR-124
                /* block
                   COR-125 */
                /**
                 * Docblock COR-126.
                 */
                final class Planted {}
                PHP,
        ];

        $this->assertSame(
            [
                $this->violation('app/Planted.php', 2, 'COR-123'),
                $this->violation('app/Planted.php', 3, 'COR-124'),
                $this->violation('app/Planted.php', 5, 'COR-125'),
                $this->violation('app/Planted.php', 7, 'COR-126'),
            ],
            $this->violations($files),
        );
    }

    #[Test]
    public function sql_shell_yaml_jq_and_makefile_comments_are_reported(): void
    {
        $files = [
            'database/reports/planted.sql' => "SELECT '…'; -- dash AGN-136\n/* block\n AGN-137 */ SELECT 'AGN-1 -- in a string';\n",
            'bin/planted' => "#!/usr/bin/env bash\necho \"no # AGN-2 here\" # AGN-138\n",
            'scripts/planted.sh' => "  # AGN-139\n",
            'compose.yaml' => "services: … # AGN-140\n  app: 'quoted # AGN-3'\n",
            'database/planted.jq' => "# AGN-141\n.a\n",
            'Makefile' => "lint: ## AGN-142\n\t@echo \"AGN-4\"\n\t@# AGN-143\n",
            'artisan' => "#!/usr/bin/env php\n<?php\n// AGN-144\n\$a = 'AGN-5';\n",
        ];

        $this->assertSame(
            [
                $this->violation('database/reports/planted.sql', 1, 'AGN-136'),
                $this->violation('database/reports/planted.sql', 3, 'AGN-137'),
                $this->violation('bin/planted', 2, 'AGN-138'),
                $this->violation('scripts/planted.sh', 1, 'AGN-139'),
                $this->violation('compose.yaml', 1, 'AGN-140'),
                $this->violation('database/planted.jq', 1, 'AGN-141'),
                $this->violation('Makefile', 1, 'AGN-142'),
                $this->violation('Makefile', 3, 'AGN-143'),
                $this->violation('artisan', 3, 'AGN-144'),
            ],
            $this->violations($files),
        );
    }

    #[Test]
    public function ids_in_string_literals_and_unscanned_files_pass(): void
    {
        $files = [
            'app/Bench.php' => "<?php\necho 'the COR-252 seed';\n\$x = \"SHP-9 // not a comment\";\n",
            'bin/no-shebang' => "# COR-1\n",
            'bin/python-tool' => "#!/usr/bin/env python3\n# COR-2\n",
            'docs/notes.md' => "<!-- COR-3 -->\n",
            'vendor/pkg/Lib.php' => "<?php\n// COR-4\n",
            'app/Sku.php' => "<?php\n// SKU ABCCOR-5 and COR-6X are not IDs\n",
            '.github/workflows/conflict-label.yml' => "# Vendored by ~/.agents/bin/tool sync; edit the harness\n# COR-7\n",
            '.github/scripts/conflict-label.sh' => "#!/usr/bin/env bash\n# Vendored by ~/.agents/bin/tool sync\n# COR-8\n",
        ];

        $this->assertSame([], $this->violations($files));
    }

    #[Test]
    public function a_vendored_header_exempts_only_a_listed_path_that_opens_with_it(): void
    {
        $files = [
            'scripts/unlisted.sh' => "# Vendored by ~/.agents/bin/tool sync\n# COR-9\n",
            '.github/scripts/conflict-label.sh' => "# COR-10\n# Vendored by ~/.agents/bin/tool sync\n",
        ];

        $this->assertSame(
            [
                $this->violation('scripts/unlisted.sh', 2, 'COR-9'),
                $this->violation('.github/scripts/conflict-label.sh', 1, 'COR-10'),
            ],
            $this->violations($files),
        );
    }

    #[Test]
    public function every_team_key_is_matched(): void
    {
        $comment = \implode(' ', \array_map(static fn(string $key): string => $key . '-7', LinearIdCommentCheck::TEAM_KEYS));

        $this->assertSame(
            \array_map(fn(string $key): string => $this->violation('app/Keys.php', 2, $key . '-7'), LinearIdCommentCheck::TEAM_KEYS),
            $this->violations(['app/Keys.php' => "<?php\n// {$comment}\n"]),
        );
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], LinearIdCommentCheck::violations([], static fn(string $path): string => ''));
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<string>
     */
    private function violations(array $files): array
    {
        return LinearIdCommentCheck::violations(\array_keys($files), static fn(string $path): string => $files[$path]);
    }

    private function violation(string $path, int $line, string $id): string
    {
        return \sprintf('%s:%d holds Linear issue ID %s in a comment; %s', $path, $line, $id, LinearIdCommentCheck::FIX);
    }
}
