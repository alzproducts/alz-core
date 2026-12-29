<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\ResponseParserTranslatesFailureRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ResponseParserTranslatesFailureRule>
 */
final class ResponseParserTranslatesFailureRuleTest extends RuleTestCase
{
    private const string TIP = 'A parse failure is a broken API contract: log it, then throw InvalidApiResponseException, which is never retried. Canonical: LinnworksResponseParserTrait::mapDtosFromArray().';

    protected function getRule(): Rule
    {
        return new ResponseParserTranslatesFailureRule();
    }

    public function testFlagsParseFailuresThatAreNotLoggedAndTranslated(): void
    {
        // intentional: PHPStan resolves the fixture DTO by reflection, and its App namespace is not autoloaded from tests.
        require_once __DIR__ . '/Fixtures/ResponseParserTranslatesFailureRule/Parsers.php';

        $this->analyse([__DIR__ . '/Fixtures/ResponseParserTranslatesFailureRule/Parsers.php'], [
            ['A response parser builds a DTO outside a try that catches CannotCreateData.', 19, self::TIP],
            ['A response parser builds a DTO outside a try that catches CannotCreateData.', 24, self::TIP],
            ['A response parser builds a DTO outside a try that catches CannotCreateData.', 56, self::TIP],
            ['A response parser catches a parse failure without logging it.', 31, self::TIP],
            ['A response parser catches a parse failure without throwing InvalidApiResponseException.', 40, self::TIP],
            ['A response parser refuses a response without logging it.', 50, self::TIP],
        ]);
    }
}
