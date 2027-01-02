<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\MultipleWritesNeedTransactionRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<MultipleWritesNeedTransactionRule>
 */
final class MultipleWritesNeedTransactionRuleTest extends RuleTestCase
{
    private const string FIXTURE = __DIR__ . '/Fixtures/MultipleWritesNeedTransactionRule/Repositories.php';

    private const string UNPROTECTED = 'App\\Infrastructure\\RuleFixture\\Repositories\\UnprotectedRepository';

    private const string TIP = 'Wrap the writes in $this->eloquentGateway->transact(), or make the method private and call it only inside a transaction.';

    /**
     * The test container reflects only autoloadable classes, and this fixture holds several classes in one file.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        require_once self::FIXTURE;
    }

    protected function getRule(): Rule
    {
        return new MultipleWritesNeedTransactionRule();
    }

    /**
     * The fixture's ProtectedRepository makes several writes too, in private methods called only inside a transaction,
     * directly or through each other: an error on it would fail this test.
     */
    public function testErrorForSeveralWritesUnlessEveryCallerRunsThemInATransaction(): void
    {
        $this->analyse([self::FIXTURE], [
            self::error('replace', 16),
            self::error('rename', 22),
            self::error('addThroughHelper', 28),
            self::error('onlyOneInside', 34),
            self::error('replaceHalfProtected', 46),
            self::error('writeAfterCommit', 52),
        ]);
    }

    /**
     * @return array{string, int, string}
     */
    private static function error(string $method, int $line): array
    {
        return [\sprintf('%s::%s() makes several database writes with no transaction around them.', self::UNPROTECTED, $method), $line, self::TIP];
    }
}
