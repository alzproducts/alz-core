<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Support\ExternalStateRead;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Domain code is deterministic: it never reads the clock, randomness, the environment, the filesystem or the
 * network. Callers pass those values in.
 *
 * @implements Rule<Expr>
 */
final readonly class DomainPurityRule implements Rule
{
    public function __construct(private string $namespacePrefix = 'App\\Domain\\') {}

    public function getNodeType(): string
    {
        return Expr::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! \str_starts_with($scope->getNamespace() . '\\', $this->namespacePrefix)) {
            return [];
        }

        $read = ExternalStateRead::any($node, $scope);
        if ($read === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Domain code reads %s.', $read))
                ->identifier('alz.domainPurity')
                ->tip('Pass the value in as a constructor or method argument from Application or Infrastructure.')
                ->build(),
        ];
    }
}
