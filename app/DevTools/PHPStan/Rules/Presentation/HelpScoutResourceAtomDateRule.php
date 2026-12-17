<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use DateTimeInterface;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;

/**
 * HelpScout resources emit dates as `DateTimeInterface::ATOM`: the alz-admin Zod schemas parse that format.
 *
 * @implements Rule<MethodCall>
 */
final class HelpScoutResourceAtomDateRule implements Rule
{
    private const string NAMESPACE = 'App\\Presentation\\Http\\HelpScout\\Resources';

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isDateFormatCall($node, $scope) || self::formatsAtom($node, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Format HelpScout resource dates with DateTimeInterface::ATOM.')
                ->identifier('alz.helpScoutResourceAtomDate')
                ->build(),
        ];
    }

    private static function isDateFormatCall(MethodCall $node, Scope $scope): bool
    {
        if (! \str_starts_with($scope->getNamespace() ?? '', self::NAMESPACE)) {
            return false;
        }

        if (! $node->name instanceof Identifier || $node->name->toLowerString() !== 'format') {
            return false;
        }

        $receiver = $scope->getType($node->var);

        return (new ObjectType(DateTimeInterface::class))->isSuperTypeOf(TypeCombinator::removeNull($receiver))->yes();
    }

    private static function formatsAtom(MethodCall $node, Scope $scope): bool
    {
        $arg = $node->getArgs()[0] ?? null;

        if (! $arg instanceof Arg || ! $arg->value instanceof ClassConstFetch) {
            return false;
        }

        $constant = $arg->value;

        return $constant->name instanceof Identifier
            && $constant->name->toString() === 'ATOM'
            && $constant->class instanceof Node\Name
            && (new ObjectType(DateTimeInterface::class))->isSuperTypeOf(new ObjectType($scope->resolveName($constant->class)))->yes();
    }
}
