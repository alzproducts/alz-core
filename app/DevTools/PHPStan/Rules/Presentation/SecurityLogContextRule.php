<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Security events are queried by event, path and ip; a record missing one drops out of those queries.
 *
 * @implements Rule<MethodCall>
 */
final class SecurityLogContextRule implements Rule
{
    private const array REQUIRED_KEYS = ['event', 'path', 'ip'];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isSecurityChannel($node->var, $scope) || $node->isFirstClassCallable()) {
            return [];
        }

        $context = $node->getArgs()[1]->value ?? null;
        $missing = \array_values(\array_diff(self::REQUIRED_KEYS, $context instanceof Array_ ? self::keys($context) : []));

        if ($missing === []) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Security log context lacks %s.', \implode(', ', $missing)))
                ->identifier('alz.securityLogContext')
                ->tip('Pass a literal context array with event, path, ip and, where known, user_id and email.')
                ->build(),
        ];
    }

    private static function isSecurityChannel(Node $var, Scope $scope): bool
    {
        if (! $var instanceof StaticCall || ! $var->class instanceof Name || ! $var->name instanceof Identifier || $var->name->toLowerString() !== 'channel') {
            return false;
        }

        $channel = $var->getArgs()[0]->value ?? null;

        return \mb_strtolower($scope->resolveName($var->class)) === 'illuminate\\support\\facades\\log'
            && $channel instanceof String_
            && $channel->value === 'security';
    }

    /**
     * @return list<string>
     */
    private static function keys(Array_ $context): array
    {
        $keys = [];

        foreach ($context->items as $item) {
            if ($item->key instanceof String_) {
                $keys[] = $item->key->value;
            }
        }

        return $keys;
    }
}
