<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<ClassMethod>
 */
final class NoSdkExceptionsInThrowsRule implements Rule
{
    /** @var array<string, array<string, string>> */
    private static array $useMapCache = [];

    /** @var array<string, true> */
    private const array ALLOWED_PHP_EXCEPTIONS = [
        'Throwable' => true,
        'Exception' => true,
        'Error' => true,
        'RuntimeException' => true,
        'LogicException' => true,
        'InvalidArgumentException' => true,
        'BadMethodCallException' => true,
        'DomainException' => true,
        'RangeException' => true,
        'OverflowException' => true,
        'UnderflowException' => true,
        'UnexpectedValueException' => true,
        'LengthException' => true,
        'OutOfRangeException' => true,
        'OutOfBoundsException' => true,
        'TypeError' => true,
        'ValueError' => true,
        'JsonException' => true,
        'DateMalformedStringException' => true,
        'SoapFault' => true,
    ];

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isApplicableMethod($node, $scope)) {
            return [];
        }

        $throwsClasses = self::extractThrowsAnnotations($node);

        if ($throwsClasses === []) {
            return [];
        }

        return self::findViolations($throwsClasses, $scope);
    }

    private static function isApplicableMethod(ClassMethod $node, Scope $scope): bool
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null || ! \str_starts_with($namespace, 'App\\Infrastructure')) {
            return false;
        }

        return ! $node->isPrivate();
    }

    /**
     * @return list<string>
     */
    private static function extractThrowsAnnotations(ClassMethod $node): array
    {
        $docComment = $node->getDocComment();

        if ($docComment === null) {
            return [];
        }

        \preg_match_all('/@throws\s+([\w\\\\]+)/', $docComment->getText(), $matches);

        return $matches[1];
    }

    /**
     * @param list<string> $throwsClasses
     * @return list<IdentifierRuleError>
     */
    private static function findViolations(array $throwsClasses, Scope $scope): array
    {
        $useMap = self::buildUseMap($scope->getFile());
        $namespace = $scope->getNamespace() ?? '';
        $errors = [];

        foreach ($throwsClasses as $throwsClass) {
            $fqcn = self::resolveClassName($throwsClass, $namespace, $useMap);

            if (! self::isAllowedExceptionClass($fqcn)) {
                $errors[] = self::buildViolationError($throwsClass);
            }
        }

        return $errors;
    }

    private static function buildViolationError(string $throwsClass): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            \sprintf(
                '@throws %s references a vendor/SDK exception. '
                . 'Infrastructure must translate SDK exceptions to Domain exceptions.',
                $throwsClass,
            ),
        )
            ->identifier('alz.noSdkExceptionsInThrows')
            ->build();
    }

    private static function isAllowedExceptionClass(string $fqcn): bool
    {
        if (\str_starts_with($fqcn, 'App\\Domain\\')) {
            return true;
        }

        if (\str_starts_with($fqcn, 'App\\Infrastructure\\')) {
            return true;
        }

        return ! \str_contains($fqcn, '\\') && isset(self::ALLOWED_PHP_EXCEPTIONS[$fqcn]);
    }

    /**
     * @return array<string, string>
     */
    private static function buildUseMap(string $filePath): array
    {
        if (isset(self::$useMapCache[$filePath])) {
            return self::$useMapCache[$filePath];
        }

        $content = \file_get_contents($filePath);
        $map = $content !== false ? self::parseUseStatements($content) : [];
        self::$useMapCache[$filePath] = $map;

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private static function parseUseStatements(string $content): array
    {
        \preg_match_all('/^use\s+([\w\\\\]+?)(?:\s+as\s+(\w+))?\s*;/m', $content, $matches, PREG_SET_ORDER);

        $map = [];

        foreach ($matches as $match) {
            $fqcn = $match[1];
            $parts = \explode('\\', $fqcn);
            $alias = $match[2] ?? $parts[\array_key_last($parts)];
            $map[$alias] = $fqcn;
        }

        return $map;
    }

    /**
     * @param array<string, string> $useMap
     */
    private static function resolveClassName(string $name, string $namespace, array $useMap): string
    {
        $trimmed = \mb_ltrim($name, '\\');

        if ($name !== $trimmed) {
            return $trimmed;
        }

        return self::resolveFromUseMap($name, $useMap) ?? $namespace . '\\' . $name;
    }

    /**
     * @param array<string, string> $useMap
     */
    private static function resolveFromUseMap(string $name, array $useMap): ?string
    {
        $parts = \explode('\\', $name);
        $firstPart = $parts[0];

        if (! isset($useMap[$firstPart])) {
            return null;
        }

        if (\count($parts) === 1) {
            return $useMap[$firstPart];
        }

        \array_shift($parts);

        return $useMap[$firstPart] . '\\' . \implode('\\', $parts);
    }
}
