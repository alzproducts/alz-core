<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A UseCase exposes one public method, so its interface stays simple for callers.
 *
 * Applies to classes in `*UseCase.php` files under `Application/**\/UseCases/`. The constructor is not counted.
 * Split extra public steps into private methods, or move shared logic into a collaborator.
 *
 * @implements Rule<InClassNode>
 */
final class UseCaseSinglePublicMethodRule implements Rule
{
    private const string USE_CASE_PATH_PATTERN = '#/Application/(?:.+/)?UseCases/[^/]+UseCase\.php$#';

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (\preg_match(self::USE_CASE_PATH_PATTERN, \str_replace('\\', '/', $scope->getFile())) !== 1) {
            return [];
        }

        $public = $this->publicMethodNames($node);

        if (\count($public) <= 1) {
            return [];
        }

        return [$this->error($node->getClassReflection()->getDisplayName(), $public)];
    }

    /**
     * @param list<string> $public
     */
    private function error(string $className, array $public): IdentifierRuleError
    {
        return RuleErrorBuilder::message(\sprintf(
            'UseCase %s declares %d public methods (%s). A UseCase has a single public method.',
            $className,
            \count($public),
            \implode(', ', $public),
        ))
            ->identifier('alz.useCaseSinglePublicMethod')
            ->tip('Make the extra steps private, or move them into a collaborator the UseCase calls.')
            ->build();
    }

    /**
     * @return list<string>
     */
    private function publicMethodNames(InClassNode $node): array
    {
        $names = [];

        foreach ($node->getOriginalNode()->getMethods() as $method) {
            if ($this->countsAsPublic($method)) {
                $names[] = $method->name->toString();
            }
        }

        return $names;
    }

    private function countsAsPublic(ClassMethod $method): bool
    {
        return $method->isPublic() && $method->name->toLowerString() !== '__construct';
    }
}
