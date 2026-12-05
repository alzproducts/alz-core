<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Support;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;

/**
 * Names the external state a call reads (clock, randomness, environment, filesystem, network), or null.
 */
final class ExternalStateRead
{
    private const array CLOCK_FUNCTIONS = ['now', 'today', 'time', 'microtime', 'hrtime'];

    private const array CLOCK_FORMAT_FUNCTIONS = ['date', 'gmdate', 'mktime', 'gmmktime'];

    private const array CLOCK_STATIC_METHODS = ['now', 'today', 'yesterday', 'tomorrow'];

    private const array CLOCK_CLASSES = [
        'carbon\carbon', 'carbon\carbonimmutable', 'illuminate\support\carbon', 'illuminate\support\facades\date',
    ];

    private const array DATE_TIME_CLASSES = [
        'datetime', 'datetimeimmutable', 'carbon\carbon', 'carbon\carbonimmutable', 'illuminate\support\carbon',
    ];

    private const array OTHER_FUNCTIONS = [
        'rand' => 'randomness', 'mt_rand' => 'randomness', 'random_int' => 'randomness', 'random_bytes' => 'randomness',
        'uniqid' => 'randomness', 'lcg_value' => 'randomness', 'array_rand' => 'randomness', 'shuffle' => 'randomness',
        'str_shuffle' => 'randomness',
        'getenv' => 'the environment', 'putenv' => 'the environment', 'env' => 'the environment',
        'fopen' => 'the filesystem', 'file' => 'the filesystem', 'glob' => 'the filesystem', 'scandir' => 'the filesystem',
        'opendir' => 'the filesystem', 'is_file' => 'the filesystem', 'is_dir' => 'the filesystem', 'unlink' => 'the filesystem',
        'mkdir' => 'the filesystem', 'fsockopen' => 'the network', 'stream_socket_client' => 'the network',
    ];

    private const array OTHER_STATIC_METHODS = [
        'illuminate\support\str' => ['uuid', 'orderedUuid', 'ulid', 'random', 'password'],
        'ramsey\uuid\uuid' => ['uuid1', 'uuid4', 'uuid6', 'uuid7'],
    ];

    public static function clock(Node $node, Scope $scope): bool
    {
        return match (true) {
            $node instanceof FuncCall => self::isClockFunction($node),
            $node instanceof StaticCall => self::isStaticCallOn($node, $scope, self::CLOCK_CLASSES, self::CLOCK_STATIC_METHODS),
            $node instanceof New_ => self::isArgumentlessDateTime($node, $scope),
            default => false,
        };
    }

    /** @return non-empty-string|null what the call reads */
    public static function any(Node $node, Scope $scope): ?string
    {
        if (self::clock($node, $scope)) {
            return 'the clock';
        }

        return match (true) {
            $node instanceof FuncCall => self::otherFunctionRead($node),
            $node instanceof StaticCall => self::otherStaticRead($node, $scope),
            $node instanceof Variable && \in_array($node->name, ['_ENV', '_SERVER'], true) => 'the environment',
            default => null,
        };
    }

    /** @return non-empty-string|null */
    private static function otherStaticRead(StaticCall $node, Scope $scope): ?string
    {
        foreach (self::OTHER_STATIC_METHODS as $class => $methods) {
            if (self::isStaticCallOn($node, $scope, [$class], $methods)) {
                return 'randomness';
            }
        }

        return null;
    }

    /** @return non-empty-string|null */
    private static function otherFunctionRead(FuncCall $node): ?string
    {
        $name = self::functionName($node);
        if ($name === null) {
            return null;
        }

        if (\str_starts_with($name, 'curl_')) {
            return 'the network';
        }

        if (\str_starts_with($name, 'file_')) {
            return 'the filesystem';
        }

        return self::OTHER_FUNCTIONS[$name] ?? null;
    }

    private static function isClockFunction(FuncCall $node): bool
    {
        $name = self::functionName($node);

        if (\in_array($name, self::CLOCK_FUNCTIONS, true)) {
            return true;
        }

        if ($name === 'date_create' || $name === 'date_create_immutable') {
            return self::isNowArgument($node->getArgs()[0] ?? null);
        }

        // date('Y') and mktime() read the clock; date('Y', $timestamp) does not.
        return \in_array($name, self::CLOCK_FORMAT_FUNCTIONS, true) && \count($node->getArgs()) < ($name === 'date' || $name === 'gmdate' ? 2 : 6);
    }

    private static function functionName(FuncCall $node): ?string
    {
        return $node->name instanceof Name ? \mb_strtolower($node->name->getLast()) : null;
    }

    /**
     * @param list<string> $classes lower-case FQCNs
     * @param list<string> $methods
     */
    private static function isStaticCallOn(StaticCall $node, Scope $scope, array $classes, array $methods): bool
    {
        if (! $node->class instanceof Name || ! $node->name instanceof Identifier) {
            return false;
        }

        $class = \mb_strtolower(\mb_ltrim($scope->resolveName($node->class), '\\'));
        $method = \mb_strtolower($node->name->toString());

        return \in_array($class, $classes, true) && \in_array($method, \array_map('mb_strtolower', $methods), true);
    }

    private static function isArgumentlessDateTime(New_ $node, Scope $scope): bool
    {
        if (! $node->class instanceof Name) {
            return false;
        }

        $class = \mb_strtolower(\mb_ltrim($scope->resolveName($node->class), '\\'));
        if (! \in_array($class, self::DATE_TIME_CLASSES, true)) {
            return false;
        }

        return self::isNowArgument($node->getArgs()[0] ?? null);
    }

    private static function isNowArgument(?Arg $first): bool
    {
        return $first === null || ($first->value instanceof String_ && \mb_strtolower($first->value->value) === 'now');
    }
}
