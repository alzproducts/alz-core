<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Checkout;

use App\Application\Contracts\Checkout\BasketRecoveryQueryInterface;
use App\Presentation\Http\Checkout\Controllers\BasketRecoveryController;
use App\Presentation\Http\Checkout\DTOs\BasketRecoveryRequestDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(BasketRecoveryController::class)]
#[CoversClass(BasketRecoveryRequestDTO::class)]
final class BasketRecoveryControllerTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function acceptedFilters(): iterable
    {
        yield 'true' => ['?only_needs_update=true', true];
        yield 'false' => ['?only_needs_update=false', false];
        yield '1' => ['?only_needs_update=1', true];
        yield '0' => ['?only_needs_update=0', false];
        yield 'left out' => ['', true];
        yield 'blank' => ['?only_needs_update=', true];
    }

    #[Test]
    #[DataProvider('acceptedFilters')]
    public function accepts_only_needs_update_as_a_boolean_string(string $query, bool $expected): void
    {
        $this->mock(BasketRecoveryQueryInterface::class)
            ->shouldReceive('getMatches')->once()->with(4, $expected)->andReturn([]);

        $this->asApprovedUser()->getJson('/api/checkout/basket-recovery' . $query)->assertOk();
    }

    #[Test]
    public function refuses_any_other_only_needs_update_value(): void
    {
        $this->mock(BasketRecoveryQueryInterface::class)->shouldNotReceive('getMatches');

        $this->asApprovedUser()->getJson('/api/checkout/basket-recovery?only_needs_update=yes')->assertUnprocessable();
    }
}
