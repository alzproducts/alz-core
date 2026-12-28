<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Exceptions\DatabaseThrowsUseParentRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DatabaseThrowsUseParentRule>
 */
final class DatabaseThrowsUseParentRuleTest extends RuleTestCase
{
    private const string FIXTURE = __DIR__ . '/Fixtures/DatabaseThrowsUseParentRule/Docblocks.php';

    /**
     * The test container reflects only autoloadable classes, and the fixture's namespace is not one.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        require_once self::FIXTURE;
    }

    protected function getRule(): Rule
    {
        return new DatabaseThrowsUseParentRule();
    }

    public function testErrorForADocblockNamingBothDatabaseExceptions(): void
    {
        $this->analyse([self::FIXTURE], [
            [
                '@throws names both DatabaseOperationFailedException and DuplicateRecordException: declare DatabaseExceptionInterface, which also covers a database outage.',
                20,
            ],
        ]);
    }
}
