<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class JobMustImplementShouldQueueRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $classReflection = $node->getClassReflection();

        if (! ConcreteJobClass::matches($classReflection)) {
            return [];
        }

        if ($classReflection->implementsInterface('Illuminate\Contracts\Queue\ShouldQueue')) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Job must implement ShouldQueue. All jobs run asynchronously.',
            )
                ->identifier('alz.jobMustImplementShouldQueue')
                ->build(),
        ];
    }
}
