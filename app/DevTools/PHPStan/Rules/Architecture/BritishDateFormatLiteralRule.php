<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use App\Domain\Shared\ValueObjects\DateFormat;
use PhpParser\Node;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<String_>
 */
final class BritishDateFormatLiteralRule implements Rule
{
    public function getNodeType(): string
    {
        return String_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! \str_contains($node->value, DateFormat::DEFAULT_DATE_FORMAT) || $scope->getClassReflection()?->getName() === DateFormat::class) {
            return [];
        }

        return [
            RuleErrorBuilder::message('British date format written as a literal.')
                ->identifier('alz.britishDateFormatLiteral')
                ->tip('Use a DateFormat constant.')
                ->build(),
        ];
    }
}
