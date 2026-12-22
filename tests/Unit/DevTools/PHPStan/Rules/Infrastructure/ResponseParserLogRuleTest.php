<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\ResponseParserLogRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ResponseParserLogRule>
 */
final class ResponseParserLogRuleTest extends RuleTestCase
{
    private const string TIP = "A parse failure: Log::critical() with 'error' => the message and 'response_type' => get_debug_type(\$response). Canonical: LinnworksResponseParserTrait::logParsingFailure(). A refused request: 'response_message' => the vendor's own message. Canonical: LinnworksErrorHandler::handlePermanentBadRequest().";

    protected function getRule(): Rule
    {
        return new ResponseParserLogRule();
    }

    public function testFlagsRawResponsesAndOtherLevels(): void
    {
        // intentional: PHPStan resolves the fixture trait by reflection, and its App namespace is not autoloaded from tests.
        require_once __DIR__ . '/Fixtures/ResponseParserLogRule/Parsers.php';

        $this->analyse([__DIR__ . '/Fixtures/ResponseParserLogRule/Parsers.php'], [
            ['Log context carries a raw vendor response.', 15, self::TIP],
            ['A response parser logs a parse failure at critical.', 16, self::TIP],
            ['Log context carries a raw vendor response.', 32, self::TIP],
            ['Log context carries a raw vendor response.', 33, self::TIP],
        ]);
    }
}
