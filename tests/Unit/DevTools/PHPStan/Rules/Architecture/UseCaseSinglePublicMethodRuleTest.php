<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\UseCaseSinglePublicMethodRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<UseCaseSinglePublicMethodRule>
 */
final class UseCaseSinglePublicMethodRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/UseCaseSinglePublicMethodRule/Application/Demo';

    protected function getRule(): Rule
    {
        return new UseCaseSinglePublicMethodRule();
    }

    public function testNoErrorForOnePublicMethodBesideConstructorAndNonPublicMethods(): void
    {
        $this->analyse([self::FIXTURES . '/UseCases/ValidDemoUseCase.php'], []);
    }

    public function testErrorForMoreThanOnePublicMethod(): void
    {
        $this->analyse(
            [self::FIXTURES . '/UseCases/InvalidDemoUseCase.php'],
            [
                [
                    'UseCase App\DevTools\PHPStan\Rules\Architecture\Fixtures\UseCaseSinglePublicMethodRule\Application\Demo\UseCases\InvalidDemoUseCase declares 3 public methods (first, second, third). A UseCase has a single public method.',
                    7,
                    'Make the extra steps private, or move them into a collaborator the UseCase calls.',
                ],
            ],
        );
    }

    public function testNoErrorOutsideUseCaseFiles(): void
    {
        $this->analyse([self::FIXTURES . '/Results/NotAUseCaseFile.php'], []);
    }
}
