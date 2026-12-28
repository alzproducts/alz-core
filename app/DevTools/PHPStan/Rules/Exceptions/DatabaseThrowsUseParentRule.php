<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<Stmt>
 */
final class DatabaseThrowsUseParentRule implements Rule
{
    public function getNodeType(): string
    {
        return Stmt::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $docblock = $node instanceof VirtualNode ? null : $node->getDocComment()?->getText();

        if ($docblock === null || ! self::declares($docblock, DatabaseOperationFailedException::class) || ! self::declares($docblock, DuplicateRecordException::class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                '@throws names both %s and %s: declare %s, which also covers a database outage.',
                \class_basename(DatabaseOperationFailedException::class),
                \class_basename(DuplicateRecordException::class),
                \class_basename(DatabaseExceptionInterface::class),
            ))
                ->identifier('alz.databaseThrowsUseParent')
                ->build(),
        ];
    }

    /**
     * @param class-string $exception
     */
    private static function declares(string $docblock, string $exception): bool
    {
        return \preg_match('/@throws\s+(?:\S*[\\\\|])?' . \class_basename($exception) . '\b/', $docblock) === 1;
    }
}
