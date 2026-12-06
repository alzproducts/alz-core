<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Ban borrowing a database connection from an Eloquent model or builder — use DatabaseGateway instead.
 *
 * `SomeModel::query()->getConnection()` ties raw SQL to an unrelated model and hides the
 * query from the gateway that owns connection access. Query-builder receivers are not
 * flagged: their connection already came from the gateway.
 *
 * @implements Rule<MethodCall>
 */
final class NoBorrowedModelConnectionRule implements Rule
{
    /** @var list<class-string> */
    private const array ELOQUENT_RECEIVERS = [Builder::class, Model::class];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Identifier || $node->name->toLowerString() !== 'getconnection') {
            return [];
        }

        if (! self::isEloquentReceiver($scope, $node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Use DatabaseGateway::connection() for raw SQL — '
                . 'do not borrow the connection from an Eloquent model or builder.',
            )
                ->identifier('alz.noBorrowedModelConnection')
                ->build(),
        ];
    }

    private static function isEloquentReceiver(Scope $scope, MethodCall $node): bool
    {
        $receiver = $scope->getType($node->var);

        foreach (self::ELOQUENT_RECEIVERS as $class) {
            if (new ObjectType($class)->isSuperTypeOf($receiver)->yes()) {
                return true;
            }
        }

        return false;
    }
}
