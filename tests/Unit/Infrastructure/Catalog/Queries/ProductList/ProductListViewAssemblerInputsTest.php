<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Catalog\Queries\ProductList;

use App\Infrastructure\Catalog\Queries\ProductList\ProductListViewAssembler;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ProductListViewAssemblerInputsTest extends TestCase
{
    private const string DIR = __DIR__ . '/../../../../../../app/Infrastructure/Catalog/Queries/ProductList/';

    private const array ALLOWED_ASSEMBLER_IMPORTS = [
        'App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException',
        'App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList',
        'App\Domain\Catalog\Product\Enums\ProductInclude',
        'App\Domain\Catalog\Product\ValueObjects\Popularity',
        'App\Domain\Catalog\Product\ValueObjects\ProductInventory',
        'App\Domain\Catalog\Product\ValueObjects\ProductLinks',
        'App\Domain\Catalog\Product\ValueObjects\ProductStock',
        'App\Domain\Catalog\Product\ValueObjects\ProductVariationView',
        'App\Domain\Catalog\Product\ValueObjects\ProductView',
        'App\Domain\Catalog\Product\ValueObjects\ProductViewMeta',
        'App\Domain\Catalog\Product\ValueObjects\Stock',
        'App\Domain\Exceptions\Data\MissingRequiredDataException',
        'App\Infrastructure\Catalog\Product\Mappers\ProductCustomFieldExtractor',
        'App\Infrastructure\Shopwired\ShopwiredAdminUrlResolver',
        'Webmozart\Assert\Assert',
    ];

    private const string AMBIENT_READ = '/(?<![\w>$:])\\\\?(app|resolve|config|env|cache|request|now|today|time|date|microtime)\s*\('
        . '|::(now|today)\s*\('
        . '|\bFacades\\\\'
        . '|new\s+\\\\?DateTime(Immutable)?\s*\(\s*\)/';

    #[Test]
    public function the_assembler_imports_only_what_its_arguments_already_carry(): void
    {
        \preg_match_all('/^use ([^;]+);$/m', self::source('ProductListViewAssembler.php'), $matches);

        self::assertSame(
            self::ALLOWED_ASSEMBLER_IMPORTS,
            $matches[1],
            ProductListViewAssembler::class . ' output is cached under the fingerprint of its inputs; anything it reads besides its arguments escapes that fingerprint.',
        );
    }

    #[Test]
    #[DataProvider('assemblerReach')]
    public function the_assembler_and_the_rows_it_reads_make_no_ambient_reads(string $file): void
    {
        self::assertDoesNotMatchRegularExpression(
            self::AMBIENT_READ,
            self::source($file),
            "{$file} feeds the cached products list view; a container, config, environment or clock read escapes the fragment fingerprint.",
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function assemblerReach(): iterable
    {
        foreach ([
            'ProductListViewAssembler.php',
            'ProductListInputRow.php',
            'ProductListVariationRow.php',
            'ProductListStockItemRow.php',
            'ProductListSupplierRow.php',
            'ProductListValue.php',
            'SharedListInputs.php',
        ] as $file) {
            yield $file => [$file];
        }
    }

    private static function source(string $file): string
    {
        $source = \file_get_contents(self::DIR . $file);
        self::assertIsString($source);

        return $source;
    }
}
