<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Database\Seeders\ProductSlice\SeedIds;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('repo-static')]
final class SaleCategorySeedSlotCopiesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function copies(): iterable
    {
        yield 'bin/stack paired fallback' => ['bin/stack', '/\[ -n "\$category" \] \|\| category=(\d+)/'];
        yield 'compose.local.yaml' => ['compose.local.yaml', "/SHOPWIRED_SALE_CATEGORY_ID: '(\\d+)'/"];
        yield 'verify compose.yaml' => ['.agents/skills/verify/compose.yaml', "/SHOPWIRED_SALE_CATEGORY_ID: '(\\d+)'/"];
        yield 'phpunit.xml' => ['phpunit.xml', '/<env name="SHOPWIRED_SALE_CATEGORY_ID" value="(\d+)"\/>/'];
    }

    #[Test]
    #[DataProvider('copies')]
    public function every_non_php_copy_names_the_seed_sale_category_slot(string $path, string $pattern): void
    {
        $this->assertSame(1, \preg_match_all($pattern, File::get(\base_path($path)), $matches), "{$path} must name the sale category once");
        $this->assertSame((string) SeedIds::SALE_CATEGORY_ID, $matches[1][0]);
    }
}
