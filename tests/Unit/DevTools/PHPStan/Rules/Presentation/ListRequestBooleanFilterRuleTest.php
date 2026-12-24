<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\ListRequestBooleanFilterRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ListRequestBooleanFilterRule>
 */
final class ListRequestBooleanFilterRuleTest extends RuleTestCase
{
    private const string TIP = 'Clients send 1 or 0; the boolean rule answers true and false with a 422 (see ListProductsRequestDTO).';

    protected function getRule(): Rule
    {
        return new ListRequestBooleanFilterRule();
    }

    public function testFlagsBooleanFiltersOfListRequestsOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/ListRequestBooleanFilterRule/Requests.php'], [
            ['Declare the boolean filter $has_image as #[Nullable, BooleanType] with a bool type.', 19, self::TIP],
            ['Declare the boolean filter $featured as #[Nullable, BooleanType] with a bool type.', 21, self::TIP],
            ['Declare the boolean filter $is_on_sale as #[Nullable, BooleanType] with a bool type.', 22, self::TIP],
        ]);
    }
}
