<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use App\Infrastructure\Jobs\AbstractJob;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A job sets its own timeout, and leaves its retries and middleware order to its retry profile and vendors.
 *
 * @implements Rule<InClassNode>
 */
final class JobQueueSettingsRule implements Rule
{
    private const array RETRY_PROPERTIES = ['tries', 'maxExceptions', 'backoff'];

    private const array RETRY_METHODS = ['middleware', 'tries', 'backoff', 'retryUntil'];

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
        $declaration = $node->getOriginalNode();

        if (! $declaration instanceof Class_ || ! ConcreteJobClass::isJobClassName($class->getName())) {
            return [];
        }

        return [
            ...($class->getName() === AbstractJob::class ? [] : self::ownRetryErrors($declaration)),
            ...self::missingTimeoutErrors($class),
        ];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function ownRetryErrors(Class_ $job): array
    {
        $properties = \array_filter(
            self::RETRY_PROPERTIES,
            static fn(string $property): bool => $job->getProperty($property) !== null || self::promotes($job, $property),
        );
        $methods = \array_filter(
            self::RETRY_METHODS,
            static fn(string $method): bool => $job->getMethod($method) !== null,
        );

        return \array_map(self::ownRetryError(...), [
            ...\array_values(\array_map(static fn(string $property): string => '$' . $property, $properties)),
            ...\array_values(\array_map(static fn(string $method): string => $method . '()', $methods)),
        ]);
    }

    private static function promotes(Class_ $job, string $property): bool
    {
        return \array_any(
            $job->getMethod('__construct')->params ?? [],
            static fn(Param $param): bool => $param->isPromoted()
                && $param->var instanceof Variable
                && $param->var->name === $property,
        );
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function missingTimeoutErrors(ClassReflection $class): array
    {
        if (! ConcreteJobClass::matches($class) || self::setsTimeout($class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Job must define the $timeout property.')
                ->identifier('alz.jobTimeout')
                ->build(),
        ];
    }

    private static function setsTimeout(ClassReflection $class): bool
    {
        return $class->hasNativeProperty('timeout')
            && $class->getNativeProperty('timeout')->getDeclaringClass()->getName() !== AbstractJob::class;
    }

    private static function ownRetryError(string $member): IdentifierRuleError
    {
        return RuleErrorBuilder::message(\sprintf('Job must not declare %s: name a RetryProfile in retryProfile() and the vendors in vendors().', $member))
            ->identifier('alz.jobOwnRetries')
            ->tip('For another retry window override retryWindowSeconds(); for a lock, skip or limiter override outerMiddleware() or innerMiddleware().')
            ->build();
    }
}
