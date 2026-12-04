<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Stmt\Echo_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Raw echo/print bypasses Artisan's output (verbosity, --quiet, styling) and the HTTP response pipeline.
 *
 * @implements Rule<Node>
 */
final class NoEchoRule implements Rule
{
    public function getNodeType(): string
    {
        return Node::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof Echo_ && ! $node instanceof Print_) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Raw %s writes straight to stdout.', $node instanceof Echo_ ? 'echo' : 'print'))
                ->identifier('alz.noEcho')
                ->tip('In a console command use $this->info(), ->warn(), ->line() or ->table(); elsewhere log or return the value.')
                ->build(),
        ];
    }
}
