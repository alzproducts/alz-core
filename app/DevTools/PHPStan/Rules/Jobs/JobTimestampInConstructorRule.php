<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use App\DevTools\PHPStan\Rules\Support\ExternalStateRead;
use Illuminate\Contracts\Queue\ShouldQueue;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A queued class must not read the clock in its constructor: the payload is serialised at dispatch, so the
 * time would be the dispatcher's, and under Octane a long-lived worker's.
 *
 * @implements Rule<ClassMethod>
 */
final class JobTimestampInConstructorRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $scope->getClassReflection();
        if ($node->name->toLowerString() !== '__construct' || $class === null || ! $class->implementsInterface(ShouldQueue::class)) {
            return [];
        }

        $errors = [];
        foreach (new NodeFinder()->find($node->stmts ?? [], static fn(Node $inner): bool => ExternalStateRead::clock($inner, $scope)) as $read) {
            $errors[] = RuleErrorBuilder::message('A queued class reads the clock in its constructor.')
                ->identifier('alz.jobTimestampInConstructor')
                ->line($read->getStartLine())
                ->tip('Compute the timestamp in handle(); the constructor runs at dispatch, not when the job runs.')
                ->build();
        }

        return $errors;
    }
}
