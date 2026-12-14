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
 * Fails a SQL heredoc or nowdoc longer than MAX_LINES in the repository's app/ directory; long queries belong in views
 * and functions that migrations under database/ create.
 * A heredoc is SQL when its label is SQL or its body starts with SELECT or WITH; a GAQL-labelled heredoc never is.
 *
 * @implements Rule<Scalar>
 */
final class LongSqlHeredocRule implements Rule
{
    public const int MAX_LINES = 30;

    private const string SQL_START_PATTERN = '/^\s*(SELECT|WITH)\b/i';

    private readonly string $appDir;

    /** @param string|null $rootDir the repository root; defaults to the one this rule lives in */
    public function __construct(?string $rootDir = null)
    {
        $this->appDir = \mb_rtrim(\str_replace('\\', '/', $rootDir ?? \dirname(__DIR__, 5)), '/') . '/app/';
    }

    public function getNodeType(): string
    {
        return Scalar::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isHeredoc($node) || ! \str_starts_with(\str_replace('\\', '/', $scope->getFile()), $this->appDir)) {
            return [];
        }

        $lines = $node->getEndLine() - $node->getStartLine() - 1;

        if ($lines <= self::MAX_LINES || ! self::isSql($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('SQL heredoc is %d lines long, over the %d-line limit.', $lines, self::MAX_LINES))
                ->identifier('alz.longSqlHeredoc')
                ->tip('Move the query into a view or function created by migration, and select from it here with bound parameters.')
                ->build(),
        ];
    }

    /** @phpstan-assert-if-true String_|InterpolatedString $node */
    private static function isHeredoc(Node $node): bool
    {
        if (! $node instanceof String_ && ! $node instanceof InterpolatedString) {
            return false;
        }

        return \in_array($node->getAttribute('kind'), [String_::KIND_HEREDOC, String_::KIND_NOWDOC], true);
    }

    private static function isSql(String_|InterpolatedString $node): bool
    {
        $label = $node->getAttribute('docLabel');
        $label = \is_string($label) ? \mb_strtoupper($label) : '';

        return $label !== 'GAQL' && ($label === 'SQL' || \preg_match(self::SQL_START_PATTERN, self::body($node)) === 1);
    }

    private static function body(String_|InterpolatedString $node): string
    {
        if ($node instanceof String_) {
            return $node->value;
        }

        $first = $node->parts[0] ?? null;

        return $first instanceof InterpolatedStringPart ? $first->value : '';
    }
}
