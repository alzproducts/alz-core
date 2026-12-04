<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Infrastructure\Linnworks\LinnworksSessionManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksSessionManagerAuthUrlTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'linnworks.application_id' => 'verify-placeholder',
            'linnworks.application_secret' => 'verify-placeholder',
            'linnworks.installation_token' => 'verify-placeholder',
        ]);
        $this->app->make(LinnworksSessionManager::class)->invalidate();
        $this->app->forgetInstance(LinnworksSessionManager::class);
        Http::fake(['*' => Http::response(['Token' => 'token', 'Server' => 'http://linnworks-fake:8080', 'TTL' => 3600])]);
    }

    #[Test]
    public function a_set_auth_url_receives_the_auth_post(): void
    {
        \config(['linnworks.auth_url' => 'http://linnworks-fake:8080/api/Auth/AuthorizeByApplication']);

        $this->app->make(LinnworksSessionManager::class)->getSession();

        $this->assertAuthPostSentTo('http://linnworks-fake:8080/api/Auth/AuthorizeByApplication');
    }

    #[Test]
    public function an_unset_auth_url_sends_the_auth_post_to_production(): void
    {
        $linnworks = Config::array('linnworks');
        unset($linnworks['auth_url']);
        \config(['linnworks' => $linnworks]);

        $this->app->make(LinnworksSessionManager::class)->getSession();

        $this->assertAuthPostSentTo('https://api.linnworks.net/api/Auth/AuthorizeByApplication');
    }

    #[Test]
    public function a_blank_auth_url_sends_the_auth_post_to_production(): void
    {
        \config(['linnworks.auth_url' => '']);

        $this->app->make(LinnworksSessionManager::class)->getSession();

        $this->assertAuthPostSentTo('https://api.linnworks.net/api/Auth/AuthorizeByApplication');
    }

    private function assertAuthPostSentTo(string $url): void
    {
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->method() === 'POST' && $request->url() === $url);
    }
}
