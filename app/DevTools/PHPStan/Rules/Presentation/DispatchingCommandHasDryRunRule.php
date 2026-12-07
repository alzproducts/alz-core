<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use Illuminate\Console\Command;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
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
final class DispatchingCommandHasDryRunRule implements Rule
{
    private const array DISPATCH_FUNCTIONS = ['dispatch', 'dispatch_sync'];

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

        if (! \str_starts_with($class->getName(), 'App\\Presentation\\Console\\Commands\\') || ! $class->is(Command::class) || $class->isAbstract()) {
            return [];
        }

        if (! self::dispatches($node->getOriginalNode()) || self::declaresDryRun($class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Console command %s dispatches jobs but has no --dry-run option.', $class->getDisplayName()))
                ->identifier('alz.dispatchingCommandHasDryRun')
                ->tip('Add {--dry-run : List what would be dispatched without dispatching} to the signature and honour it in handle().')
                ->build(),
        ];
    }

    private static function dispatches(Node $class): bool
    {
        return new NodeFinder()->findFirst($class, static function (Node $found): bool {
            if ($found instanceof FuncCall) {
                return $found->name instanceof Name && \in_array($found->name->toLowerString(), self::DISPATCH_FUNCTIONS, true);
            }

            return ($found instanceof MethodCall || $found instanceof StaticCall)
                && $found->name instanceof Identifier
                && \str_starts_with($found->name->toLowerString(), 'dispatch');
        }) !== null;
    }

    private static function declaresDryRun(ClassReflection $class): bool
    {
        $signature = $class->getNativeReflection()->getDefaultProperties()['signature'] ?? null;

        return \is_string($signature) && \str_contains($signature, '--dry-run');
    }
}
