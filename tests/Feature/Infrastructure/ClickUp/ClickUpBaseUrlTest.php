<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\ClickUp;

use App\Application\Contracts\ClickUp\UsersClientInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Infrastructure\ClickUp\ClickUpConfig;
use App\Infrastructure\ClickUp\ClickUpHttpTransport;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ClickUpBaseUrlTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([ClickUpConfig::class, ClickUpHttpTransport::class, UsersClientInterface::class] as $abstract) {
            $this->app->forgetInstance($abstract);
        }

        Http::fake(['*' => Http::response(['user' => ['id' => 1, 'username' => 'Verify User', 'email' => 'verify@example.test']])]);
    }

    #[Test]
    public function a_set_base_url_receives_the_get_user_request(): void
    {
        \config(['clickup.base_url' => 'http://clickup-fake:8080/api/v2']);

        $this->app->make(UsersClientInterface::class)->getUser(new ApiKeyToken('verify-placeholder'));

        $this->assertGetUserSentTo('http://clickup-fake:8080/api/v2/user');
    }

    #[Test]
    public function a_blank_base_url_sends_the_get_user_request_to_production(): void
    {
        \config(['clickup.base_url' => '']);

        $this->app->make(UsersClientInterface::class)->getUser(new ApiKeyToken('verify-placeholder'));

        $this->assertGetUserSentTo('https://api.clickup.com/api/v2/user');
    }

    private function assertGetUserSentTo(string $url): void
    {
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->method() === 'GET' && $request->url() === $url);
    }
}
