<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Fails SQL in app/ or a migration newer than LAST_EXEMPT_MIGRATION that reads a raw ShopWired table after FROM or
 * JOIN instead of its canonical view. A plain DELETE FROM is a write and passes.
 *
 * @implements Rule<Scalar>
 */
final class RawShopwiredTableReadRule implements Rule
{
    /** The newest migration on trunk when the rule arrived: merged migrations are never edited. */
    public const string LAST_EXEMPT_MIGRATION = '2026_12_22_400001';

    /** @var array<string, string> each banned table and what to read instead */
    public const array CANONICAL_SOURCES = [
        'shopwired.orders' => 'catalog.orders_view, or shopwired.orders_deduplicated for the order\'s own columns only',
        'shopwired.order_products' => 'shopwired.order_products_resolved',
        'shopwired.products' => 'catalog.products_view, or catalog.sku_aliases to match SKUs',
        'shopwired.product_variations' => 'catalog.product_variations_view, or catalog.sku_aliases to match SKUs',
    ];

    private const string TABLE_READ_PATTERN = '/(?<!\bDELETE\s)\b(?:FROM|JOIN)[\s(]+(?:ONLY\s+)?("?)(\w+)\1\.("?)(\w+)\3/i';

    private readonly string $appDir;

    private readonly string $migrationsDir;

    /** @param string|null $rootDir the repository root; defaults to the one this rule lives in */
    public function __construct(?string $rootDir = null)
    {
        $root = \mb_rtrim(\str_replace('\\', '/', $rootDir ?? \dirname(__DIR__, 5)), '/');
        $this->appDir = $root . '/app/';
        $this->migrationsDir = $root . '/database/migrations/';
    }

    public function getNodeType(): string
    {
        return Scalar::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof String_ && ! $node instanceof InterpolatedString) {
            return [];
        }

        if (! $this->isChecked(\str_replace('\\', '/', $scope->getFile()))) {
            return [];
        }

        return \array_map(self::error(...), self::bannedTablesRead(self::text($node)));
    }

    /** @return list<key-of<self::CANONICAL_SOURCES>> each banned table the SQL reads, once */
    public static function bannedTablesRead(string $sql): array
    {
        \preg_match_all(self::TABLE_READ_PATTERN, $sql, $matches, PREG_SET_ORDER);
        $read = \array_map(static fn(array $match): string => \mb_strtolower("{$match[2]}.{$match[4]}"), $matches);

        return \array_values(\array_intersect(\array_keys(self::CANONICAL_SOURCES), $read));
    }

    private function isChecked(string $file): bool
    {
        if (\str_starts_with($file, $this->migrationsDir)) {
            return \mb_substr(\basename($file), 0, \mb_strlen(self::LAST_EXEMPT_MIGRATION)) > self::LAST_EXEMPT_MIGRATION;
        }

        return \str_starts_with($file, $this->appDir);
    }

    /** @param key-of<self::CANONICAL_SOURCES> $table */
    private static function error(string $table): IdentifierRuleError
    {
        // intentional: phpstan/exceptions/migrations-only-raw-table-reads.neon ignores every migration error that does not start with this text.
        return RuleErrorBuilder::message(\sprintf('SQL reads the raw table %s.', $table))
            ->identifier('alz.rawShopwiredTableRead')
            ->tip(\sprintf('Read %s. AGENTS.md (Canonical SQL sources) lists them and says which raw reads are valid.', self::CANONICAL_SOURCES[$table]))
            ->build();
    }

    private static function text(String_|InterpolatedString $node): string
    {
        if ($node instanceof String_) {
            return $node->value;
        }

        // intentional: '_' is a word character, so shopwired.orders{$suffix} is not read as shopwired.orders.
        return \implode('', \array_map(
            static fn(Node $part): string => $part instanceof InterpolatedStringPart ? $part->value : '_',
            $node->parts,
        ));
    }
}
