<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Presentation\Http\Api\Controllers\CurrentUserController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(CurrentUserController::class)]
final class CurrentUserControllerTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    #[Test]
    public function returns_the_signed_in_user(): void
    {
        $this->asApprovedUser()->getJson('/api/user')
            ->assertOk()
            ->assertExactJson([
                'user_id' => 'd9dd22a9-c3ab-413b-8a93-25b462231a98',
                'email' => 'test@example.com',
            ]);
    }
}
