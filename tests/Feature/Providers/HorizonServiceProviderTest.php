<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Presentation\Http\Middleware\HorizonBasicAuthMiddleware;
use App\Providers\HorizonServiceProvider;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(HorizonServiceProvider::class)]
final class HorizonServiceProviderTest extends TestCase
{
    #[Test]
    public function the_dashboard_ships_behind_basic_auth(): void
    {
        $this->assertContains(HorizonBasicAuthMiddleware::class, \config('horizon.middleware'));
        $this->assertTrue(Gate::check('viewHorizon'));
    }

    #[Test]
    public function the_gate_closes_when_basic_auth_no_longer_guards_the_dashboard(): void
    {
        \config(['horizon.middleware' => ['web']]);

        $this->assertFalse(Gate::check('viewHorizon'));
    }
}
