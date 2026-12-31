<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use App\Domain\Exceptions\InvalidConfigurationException;
use Illuminate\Support\Facades\Config;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassMethodNode>
 */
final class ProviderConfigExceptionRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $statements = $node->getOriginalNode()->stmts ?? [];
        $finder = new NodeFinder();

        if (! \str_starts_with($node->getClassReflection()->getName(), 'App\\Providers\\')
            || $finder->findFirst($statements, static fn(Node $found): bool => self::readsConfig($found, $scope)) === null
        ) {
            return [];
        }

        return \array_values(\array_map(
            static fn(Node $throw): IdentifierRuleError => RuleErrorBuilder::message('A provider method that reads config throws something other than InvalidConfigurationException.')
                ->identifier('alz.providerConfigException')
                ->tip('Throw InvalidConfigurationException($configKey, $message) for a missing or invalid value: its config_key groups config gaps for monitoring. Move any other check to its own method.')
                ->line($throw->getStartLine())
                ->build(),
            $finder->find($statements, static fn(Node $found): bool => self::throwsOtherException($found, $scope)),
        ));
    }

    private static function readsConfig(Node $node, Scope $scope): bool
    {
        return ($node instanceof FuncCall && $node->name instanceof Name && $node->name->toLowerString() === 'config')
            || ($node instanceof StaticCall && $node->class instanceof Name && $scope->resolveName($node->class) === Config::class);
    }

    private static function throwsOtherException(Node $node, Scope $scope): bool
    {
        return $node instanceof Throw_
            && $node->expr instanceof New_
            && $node->expr->class instanceof Name
            && $scope->resolveName($node->expr->class) !== InvalidConfigurationException::class;
    }
}
