<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\LongSqlHeredocRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<LongSqlHeredocRule>
 */
final class LongSqlHeredocRuleTest extends RuleTestCase
{
    private const string TIP = 'Move the query into a view or function created by migration, and select from it here with bound parameters.';

    protected function getRule(): Rule
    {
        return new LongSqlHeredocRule(__DIR__ . '/Fixtures/LongSqlHeredocRule');
    }

    public function testErrorForSqlHeredocsOverTheLimit(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/LongSqlHeredocRule/Queries.php'], [
            ['SQL heredoc is 31 lines long, over the 30-line limit.', 9, self::TIP],
            ['SQL heredoc is 31 lines long, over the 30-line limit.', 76, self::TIP],
            ['SQL heredoc is 31 lines long, over the 30-line limit.', 180, self::TIP],
        ]);
    }

    public function testNoErrorUnderTheRootDatabaseDirectory(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/LongSqlHeredocRule/database/Migration.php'], []);
    }

    public function testADatabaseDirectoryOutsideTheRootIsNotExempt(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/LongSqlHeredocRule/app/database/Queries.php'], [
            ['SQL heredoc is 31 lines long, over the 30-line limit.', 9, self::TIP],
            ['SQL heredoc is 31 lines long, over the 30-line limit.', 76, self::TIP],
            ['SQL heredoc is 31 lines long, over the 30-line limit.', 180, self::TIP],
        ]);
    }

    public function testTheDefaultRootIsTheRepository(): void
    {
        $this->assertSame(\dirname(__DIR__, 6) . '/database/', (fn(): string => $this->databaseDir)->call(new LongSqlHeredocRule()));
    }
}
