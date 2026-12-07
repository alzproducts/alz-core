<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * View models map database views; a write against one fails at runtime or bypasses the paired write model.
 *
 * @implements Rule<CallLike>
 */
final class NoViewModelWriteRule implements Rule
{
    private const array WRITE_METHODS = [
        'save', 'savequietly', 'update', 'updatequietly', 'updateorcreate', 'updateorinsert', 'insert', 'insertorignore',
        'insertgetid', 'upsert', 'create', 'createquietly', 'forcecreate', 'firstorcreate', 'delete', 'deletequietly',
        'forcedelete', 'destroy', 'truncate', 'increment', 'decrement', 'push', 'touch',
    ];

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isWriteCall($node)) {
            return [];
        }

        $viewModel = self::viewModelClass($node, $scope);

        if ($viewModel === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('%s() called on view model %s.', self::methodName($node), $viewModel))
                ->identifier('alz.noViewModelWrite')
                ->tip('View models are read-only; write through the paired write model.')
                ->build(),
        ];
    }

    /**
     * @phpstan-assert-if-true MethodCall|NullsafeMethodCall|StaticCall $node
     */
    private static function isWriteCall(CallLike $node): bool
    {
        return ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
            && $node->name instanceof Identifier
            && \in_array($node->name->toLowerString(), self::WRITE_METHODS, true);
    }

    private static function viewModelClass(MethodCall|NullsafeMethodCall|StaticCall $node, Scope $scope): ?string
    {
        if ($node instanceof StaticCall) {
            return $node->class instanceof Name ? self::firstViewModel(new ObjectType($scope->resolveName($node->class))) : null;
        }

        $type = $scope->getType($node->var);

        return self::firstViewModel($type) ?? self::firstViewModel($type->getTemplateType(Builder::class, 'TModel'));
    }

    private static function methodName(MethodCall|NullsafeMethodCall|StaticCall $node): string
    {
        return $node->name instanceof Identifier ? $node->name->toString() : '';
    }

    private static function firstViewModel(Type $type): ?string
    {
        foreach ($type->getObjectClassReflections() as $class) {
            if (\str_ends_with($class->getName(), 'ViewModel') && $class->is(Model::class)) {
                return $class->getDisplayName();
            }
        }

        return null;
    }
}
