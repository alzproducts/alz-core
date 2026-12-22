<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Closure;
use Eris\Generator;
use Eris\TestTrait;
use ErrorException;
use Override;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * One rule per test, checked against generated inputs. The runner sets the seed, the case count and where the result goes;
 * without them a property runs a few cases and leaves no result.
 */
abstract class AbstractPropertyTestCase extends TestCase
{
    use TestTrait;

    public const string CASES_VARIABLE = 'ADVANCED_TESTS_CASES';

    public const string RESULTS_VARIABLE = 'ADVANCED_TESTS_RESULTS_DIR';

    public const string SEED_VARIABLE = 'ERIS_SEED';

    private const int DEFAULT_CASES = 100;

    private const int MAX_SHRINK_ATTEMPTS = 5000;

    private ?string $failingInput = null;

    private ?string $ruleFailure = null;

    private int $shrinkAttempts = 0;

    private bool $checked = false;

    /**
     * @param-immediately-invoked-callable $rule
     *
     * @param Closure           $rule       asserts the rule; its parameters are the generated values, which hold no objects
     * @param Generator<mixed> ...$generators
     */
    final protected function property(Closure $rule, Generator ...$generators): void
    {
        $this->checked = true;
        $cases = (int) \getenv(self::CASES_VARIABLE);
        $cases = $cases > 0 ? $cases : self::DEFAULT_CASES;
        $failure = null;

        $this->limitTo($cases);
        self::raiseWarningsAsProductionDoes();
        try {
            $this->forAll(...$generators)->then(fn(mixed ...$values) => $this->checkCase($rule, $values));
        } catch (Throwable $caught) {
            $failure = $caught;

            throw $caught;
        } finally {
            \restore_error_handler();
            $this->leaveResult($cases, $failure);
        }
    }

    #[Override]
    final protected function assertPostConditions(): void
    {
        self::assertTrue($this->checked, 'An advanced test must check its rule through property()');
    }

    /**
     * @param array<mixed> $values
     */
    private function checkCase(Closure $rule, array $values): void
    {
        // intentional: counted, not timed as Eris would, so a replay stops at the same input.
        if ($this->failingInput !== null && ++$this->shrinkAttempts > self::MAX_SHRINK_ATTEMPTS) {
            throw new ShrinkingStoppedException();
        }

        try {
            $rule(...$values);
        } catch (Throwable $failure) {
            $this->failingInput = InputText::of($values);
            $this->ruleFailure = $failure::class . ': ' . $failure->getMessage();

            // intentional: Eris shrinks assertion failures only, so any other error is turned into one.
            throw $failure instanceof AssertionFailedError
                ? $failure
                : new AssertionFailedError($this->ruleFailure, 0, $failure);
        }
    }

    private function leaveResult(int $cases, ?Throwable $failure): void
    {
        $directory = \getenv(self::RESULTS_VARIABLE);
        if ($directory === false || $directory === '') {
            return;
        }

        new PropertyResult(
            \mb_substr((string) \mb_strrchr('\\' . static::class, '\\'), 1) . '::' . $this->name(),
            (int) \getenv(self::SEED_VARIABLE),
            $cases,
            $failure === null ? null : InputText::readable($this->ruleFailure ?? $failure->getMessage()),
            $this->failingInput,
        )->writeTo($directory);
    }

    private static function raiseWarningsAsProductionDoes(): void
    {
        \set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
            if ((\error_reporting() & $level) === 0) {
                return false;
            }

            throw new ErrorException($message, 0, $level, $file, $line);
        }, E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    }
}
