<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Static_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Static properties and function-level `static $x` variables are forbidden in application code.
 *
 * Laravel Octane runs as a long-lived process — static state persists
 * across requests, causing data leaks between users and stale state bugs.
 * Use constructor injection or request-scoped singletons instead.
 *
 * @implements Rule<Node>
 */
final class NoStaticPropertiesRule implements Rule
{
    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $subject = $this->subject($node);
        $namespace = $scope->getNamespace();

        if ($subject === null || $namespace === null || ! \str_starts_with($namespace, 'App\\')) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                $subject . ' are forbidden — Octane persists them across requests. '
                . 'Use constructor injection or request-scoped singletons instead.',
            )
                ->identifier('alz.noStaticProperties')
                ->build(),
        ];
    }

    private function subject(Node $node): ?string
    {
        if ($node instanceof Static_) {
            return 'Static variables';
        }

        return $node instanceof Property && $node->isStatic() ? 'Static properties' : null;
    }
}
