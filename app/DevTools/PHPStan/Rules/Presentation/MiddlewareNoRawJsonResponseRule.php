<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * A rejection built as a raw ['error' => ...] body breaks the shared API error envelope.
 *
 * @implements Rule<CallLike>
 */
final class MiddlewareNoRawJsonResponseRule implements Rule
{
    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! MiddlewareClass::inScope($scope) || $node->isFirstClassCallable() || ! self::isJsonResponseCall($node, $scope)) {
            return [];
        }

        $body = $node->getArgs()[0]->value ?? null;

        if (! $body instanceof Array_ || ! self::hasErrorKey($body)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Middleware rejects with a raw JSON error body.')
                ->identifier('alz.middlewareNoRawJsonResponse')
                ->tip('Return new ApiErrorResponseDTO(...)->toJsonResponse() to keep the shared error envelope.')
                ->build(),
        ];
    }

    private static function isJsonResponseCall(CallLike $node, Scope $scope): bool
    {
        if ($node instanceof New_) {
            return $node->class instanceof Name && new ObjectType(JsonResponse::class)->isSuperTypeOf(new ObjectType($scope->resolveName($node->class)))->yes();
        }

        return $node instanceof MethodCall && $node->name instanceof Identifier && $node->name->toLowerString() === 'json';
    }

    private static function hasErrorKey(Array_ $body): bool
    {
        foreach ($body->items as $item) {
            if ($item->key instanceof String_ && $item->key->value === 'error') {
                return true;
            }
        }

        return false;
    }
}
