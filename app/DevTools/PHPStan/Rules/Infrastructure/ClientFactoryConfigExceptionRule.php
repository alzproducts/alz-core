<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Webmozart\Assert\Assert;

/**
 * @implements Rule<Expr>
 */
final class ClientFactoryConfigExceptionRule implements Rule
{
    private const string DOMAIN_EXCEPTIONS = 'App\\Domain\\Exceptions\\';

    public function getNodeType(): string
    {
        return Expr::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isClientFactory($scope) || (! self::throwsOtherException($node, $scope) && ! self::asserts($node, $scope))) {
            return [];
        }

        return [
            RuleErrorBuilder::message('A client factory reports a bad config value with something other than a domain exception.')
                ->identifier('alz.clientFactoryConfigException')
                ->tip('Throw InvalidConfigurationException($envVar) for a value that is missing, empty or wrong-typed: it groups config gaps for monitoring. Canonical: LinnworksClientFactory.')
                ->build(),
        ];
    }

    private static function isClientFactory(Scope $scope): bool
    {
        $name = $scope->getClassReflection()?->getName() ?? '';

        return \str_starts_with($name, 'App\\Infrastructure\\') && \str_ends_with($name, 'ClientFactory');
    }

    private static function throwsOtherException(Node $node, Scope $scope): bool
    {
        return $node instanceof Throw_
            && $node->expr instanceof New_
            && $node->expr->class instanceof Name
            && ! \str_starts_with($scope->resolveName($node->expr->class), self::DOMAIN_EXCEPTIONS);
    }

    private static function asserts(Node $node, Scope $scope): bool
    {
        return $node instanceof StaticCall
            && $node->class instanceof Name
            && $scope->resolveName($node->class) === Assert::class;
    }
}
