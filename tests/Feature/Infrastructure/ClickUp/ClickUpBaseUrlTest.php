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

    #[Override]
    protected function tearDown(): void
    {
        $this->setBaseUrlEnv(null);

        parent::tearDown();
    }

    #[Test]
    public function a_set_base_url_receives_the_get_user_request(): void
    {
        $this->setBaseUrlEnv('http://clickup-fake:8080/api/v2');

        $this->app->make(UsersClientInterface::class)->getUser(new ApiKeyToken('verify-placeholder'));

        $this->assertGetUserSentTo('http://clickup-fake:8080/api/v2/user');
    }

    #[Test]
    public function a_blank_base_url_sends_the_get_user_request_to_production(): void
    {
        $this->setBaseUrlEnv('');

        $this->app->make(UsersClientInterface::class)->getUser(new ApiKeyToken('verify-placeholder'));

        $this->assertGetUserSentTo('https://api.clickup.com/api/v2/user');
    }

    // intentional: sets the env var and re-reads config/clickup.php, so the env-to-config mapping is under test too.
    private function setBaseUrlEnv(?string $value): void
    {
        if ($value === null) {
            unset($_ENV['CLICKUP_BASE_URL'], $_SERVER['CLICKUP_BASE_URL']);
            \putenv('CLICKUP_BASE_URL');
        } else {
            $_ENV['CLICKUP_BASE_URL'] = $value;
            $_SERVER['CLICKUP_BASE_URL'] = $value;
            \putenv("CLICKUP_BASE_URL={$value}");
        }

        \config(['clickup' => require \config_path('clickup.php')]);
    }

    private function assertGetUserSentTo(string $url): void
    {
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->method() === 'GET' && $request->url() === $url);
    }
}
