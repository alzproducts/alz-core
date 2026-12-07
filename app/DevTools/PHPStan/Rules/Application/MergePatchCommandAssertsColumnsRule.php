<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Application;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class MergePatchCommandAssertsColumnsRule implements Rule
{
    private const string ASSERTION = 'assertmergepatchcolumns';

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();
        $original = $node->getOriginalNode();

        if (! self::isMergePatchCommand($class) || ($original instanceof Class_ && self::constructorAsserts($original))) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'Merge-patch command %s must call assertMergePatchColumns() in its constructor.',
                $class->getDisplayName(),
            ))
                ->identifier('alz.mergePatchCommandAssertsColumns')
                ->tip('Use AssertsMergePatchColumnsTrait and call self::assertMergePatchColumns({Field}Enum::cases(), $valuesToSet, $columnsToClear). Canonical: SaveCustomFieldGeneralSettingsCommand.')
                ->build(),
        ];
    }

    private static function isMergePatchCommand(ClassReflection $class): bool
    {
        return \str_starts_with($class->getName(), 'App\\Application\\')
            && $class->hasNativeProperty('valuesToSet')
            && $class->hasNativeProperty('columnsToClear');
    }

    private static function constructorAsserts(Class_ $class): bool
    {
        $constructor = $class->getMethod('__construct');

        if ($constructor === null) {
            return false;
        }

        $call = new NodeFinder()->findFirst($constructor->stmts ?? [], static fn(Node $found): bool => ($found instanceof StaticCall || $found instanceof MethodCall)
            && $found->name instanceof Identifier
            && $found->name->toLowerString() === self::ASSERTION);

        return $call !== null;
    }
}
