<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;

/**
 * @implements Rule<ClassLike>
 */
final class ResponseParserTranslatesFailureRule implements Rule
{
    private const array DTO_FACTORIES = ['from', 'collect'];

    public function getNodeType(): string
    {
        return ClassLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $name = $node->namespacedName?->toString() ?? '';

        if (\preg_match('/^App\\\\Infrastructure\\\\.*ResponseParser(?:Trait)?$/', $name) !== 1) {
            return [];
        }

        return [
            ...self::unguardedCallErrors($node),
            ...self::catchErrors($node),
            ...self::silentThrowErrors($node),
        ];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function unguardedCallErrors(ClassLike $class): array
    {
        $guarded = [];

        foreach (self::parseTries($class) as $try) {
            $guarded = [...$guarded, ...self::dtoCalls($try->stmts)];
        }

        $errors = [];

        foreach (self::dtoCalls($class->stmts) as $call) {
            if (! \in_array($call, $guarded, true)) {
                $errors[] = self::error('A response parser builds a DTO outside a try that catches CannotCreateData.', $call);
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function catchErrors(ClassLike $class): array
    {
        $errors = [];

        foreach (self::parseTries($class) as $try) {
            foreach (\array_filter($try->catches, self::catchesParseFailure(...)) as $catch) {
                $reached = self::withCalledMethods($catch->stmts, $class);

                if (! self::logs($reached)) {
                    $errors[] = self::error('A response parser catches a parse failure without logging it.', $catch);
                }

                if (! self::throwsInvalidResponse($reached)) {
                    $errors[] = self::error('A response parser catches a parse failure without throwing InvalidApiResponseException.', $catch);
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function silentThrowErrors(ClassLike $class): array
    {
        $errors = [];

        foreach (new NodeFinder()->findInstanceOf($class->stmts, If_::class) as $if) {
            foreach ($if->stmts as $statement) {
                $throws = $statement instanceof Expression
                    && $statement->expr instanceof Throw_
                    && self::isInvalidResponse($statement->expr->expr);

                if ($throws && ! self::logs(self::withCalledMethods($if->stmts, $class))) {
                    $errors[] = self::error('A response parser refuses a response without logging it.', $statement);
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<TryCatch>
     */
    private static function parseTries(ClassLike $class): array
    {
        return \array_values(\array_filter(
            new NodeFinder()->findInstanceOf($class->stmts, TryCatch::class),
            static fn(TryCatch $try): bool => \array_any($try->catches, self::catchesParseFailure(...)) && self::dtoCalls($try->stmts) !== [],
        ));
    }

    private static function catchesParseFailure(Catch_ $catch): bool
    {
        $failure = new ObjectType(CannotCreateData::class);

        return \array_any($catch->types, static fn(Name $type): bool => new ObjectType($type->toString())->isSuperTypeOf($failure)->yes());
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<StaticCall>
     */
    private static function dtoCalls(array $nodes): array
    {
        return \array_values(\array_filter(
            new NodeFinder()->findInstanceOf($nodes, StaticCall::class),
            static fn(StaticCall $call): bool => $call->name instanceof Identifier
                && \in_array($call->name->toLowerString(), self::DTO_FACTORIES, true)
                && self::isDto($call->class),
        ));
    }

    private static function isDto(Node $class): bool
    {
        // intentional: `$dtoClass::from()` is how a parser names its DTO, so a class held in a variable always counts.
        return ! $class instanceof Name
            || new ObjectType(Data::class)->isSuperTypeOf(new ObjectType($class->toString()))->yes();
    }

    /**
     * @param array<Node> $nodes
     *
     * @return array<Node>
     */
    private static function withCalledMethods(array $nodes, ClassLike $class): array
    {
        $followed = [];
        $pending = self::calledMethods($nodes);

        while ($pending !== []) {
            $name = \array_pop($pending);
            $body = isset($followed[$name]) ? [] : $class->getMethod($name)->stmts ?? [];
            $followed[$name] = true;
            $nodes = [...$nodes, ...$body];
            $pending = [...$pending, ...self::calledMethods($body)];
        }

        return $nodes;
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<string>
     */
    private static function calledMethods(array $nodes): array
    {
        $names = [];

        foreach (new NodeFinder()->find($nodes, self::isOwnCall(...)) as $call) {
            if (($call instanceof StaticCall || $call instanceof MethodCall) && $call->name instanceof Identifier) {
                $names[] = $call->name->toString();
            }
        }

        return $names;
    }

    private static function isOwnCall(Node $node): bool
    {
        return ($node instanceof StaticCall && $node->class instanceof Name && $node->class->isSpecialClassName())
            || ($node instanceof MethodCall && $node->var instanceof Node\Expr\Variable && $node->var->name === 'this');
    }

    /**
     * @param array<Node> $nodes
     */
    private static function logs(array $nodes): bool
    {
        return new NodeFinder()->findFirst($nodes, static fn(Node $node): bool => $node instanceof StaticCall
            && $node->class instanceof Name
            && $node->class->toString() === 'Illuminate\\Support\\Facades\\Log') !== null;
    }

    /**
     * @param array<Node> $nodes
     */
    private static function throwsInvalidResponse(array $nodes): bool
    {
        return new NodeFinder()->findFirst($nodes, static fn(Node $node): bool => $node instanceof Throw_ && self::isInvalidResponse($node->expr)) !== null;
    }

    private static function isInvalidResponse(Node $expression): bool
    {
        return $expression instanceof New_
            && $expression->class instanceof Name
            && $expression->class->toString() === InvalidApiResponseException::class;
    }

    private static function error(string $message, Node $node): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier('alz.responseParserTranslatesFailure')
            ->tip('A parse failure is a broken API contract: log it, then throw InvalidApiResponseException, which is never retried. Canonical: LinnworksResponseParserTrait::mapDtosFromArray().')
            ->line($node->getStartLine())
            ->build();
    }
}
