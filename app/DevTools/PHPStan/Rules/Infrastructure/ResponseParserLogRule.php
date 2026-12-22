<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Psr\Log\LoggerInterface;

/**
 * A vendor response holds customer data and can be large, so no Infrastructure log carries one.
 *
 * @implements Rule<CallLike>
 */
final class ResponseParserLogRule implements Rule
{
    private const array RESPONSE_KEYS = ['raw_response', 'response'];

    private const array LOG_METHODS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! \str_starts_with($scope->getNamespace() ?? '', 'App\\Infrastructure') || $node->isFirstClassCallable()) {
            return [];
        }

        $level = self::logLevel($node, $scope);

        if ($level === null) {
            return [];
        }

        $inParser = self::isResponseParser($scope);
        $levelErrors = $inParser && $level !== 'critical'
            ? [self::error('A response parser logs a parse failure at critical.', $node->getStartLine())]
            : [];

        return [...$levelErrors, ...self::contextErrors($node, $inParser, $scope)];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function contextErrors(CallLike $node, bool $inParser, Scope $scope): array
    {
        $context = $node->getArgs()[1]->value ?? null;
        $errors = [];

        foreach ($context instanceof Array_ ? $context->items : [] as $item) {
            $isRawResponse = $item->key instanceof String_ && \in_array($item->key->value, self::RESPONSE_KEYS, true);

            if ($isRawResponse || ($inParser && ! self::isScalar($item->value, $scope))) {
                $errors[] = self::error('Log context carries a raw vendor response.', $item->getStartLine());
            }
        }

        return $errors;
    }

    private static function logLevel(CallLike $node, Scope $scope): ?string
    {
        if (! $node instanceof MethodCall && ! $node instanceof StaticCall) {
            return null;
        }

        if (! $node->name instanceof Identifier || ! \in_array($node->name->toLowerString(), self::LOG_METHODS, true)) {
            return null;
        }

        $isLogger = $node instanceof MethodCall
            ? (new ObjectType(LoggerInterface::class))->isSuperTypeOf($scope->getType($node->var))->yes()
            : $node->class instanceof Name && $scope->resolveName($node->class) === 'Illuminate\\Support\\Facades\\Log';

        return $isLogger ? $node->name->toLowerString() : null;
    }

    private static function isResponseParser(Scope $scope): bool
    {
        $class = $scope->isInTrait() ? $scope->getTraitReflection() : $scope->getClassReflection();

        return $class !== null && \preg_match('/ResponseParser(?:Trait)?$/', $class->getName()) === 1;
    }

    private static function isScalar(Node\Expr $value, Scope $scope): bool
    {
        return TypeCombinator::removeNull($scope->getType($value))->isScalar()->yes();
    }

    private static function error(string $message, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier('alz.responseParserLog')
            ->tip("A parse failure: Log::critical() with 'error' => the message and 'response_type' => get_debug_type(\$response). Canonical: LinnworksResponseParserTrait::logParsingFailure(). A refused request: 'response_message' => the vendor's own message. Canonical: LinnworksErrorHandler::handlePermanentBadRequest().")
            ->line($line)
            ->build();
    }
}
