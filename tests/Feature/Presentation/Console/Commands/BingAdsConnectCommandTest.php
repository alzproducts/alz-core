<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\Contracts\BingAds\BingAdsStateStoreInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Presentation\Console\Commands\BingAdsConnectCommand;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BingAdsConnectCommand::class)]
final class BingAdsConnectCommandTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'bing-ads.client_id' => 'bing-client-id',
            'bing-ads.client_secret' => 'bing-client-secret',
            'bing-ads.refresh_token' => 'env-refresh-token',
            'bing-ads.developer_token' => 'developer-token',
            'bing-ads.account_id' => '123',
            'bing-ads.customer_id' => '456',
            'bing-ads.environment' => 'Sandbox',
        ]);
    }

    #[Test]
    public function it_prints_a_consent_url_for_the_bing_ads_scope_that_returns_to_the_callback_route(): void
    {
        $query = $this->consentQuery();

        $this->assertSame('bing-client-id', $query['client_id'] ?? null);
        $this->assertSame('code', $query['response_type'] ?? null);
        $this->assertSame('https://ads.microsoft.com/msads.manage offline_access', $query['scope'] ?? null);
        $this->assertSame(\route('bingads.callback'), $query['redirect_uri'] ?? null);
    }

    #[Test]
    public function it_names_the_redirect_uri_to_register_in_azure(): void
    {
        $this->artisan('bingads:connect')
            ->expectsOutputToContain('registered on the Bing Ads app in Azure')
            ->expectsOutputToContain('  ' . \route('bingads.callback'))
            ->assertSuccessful();
    }

    #[Test]
    public function the_printed_state_is_accepted_once_only(): void
    {
        $state = $this->consentQuery()['state'] ?? null;
        $this->assertIsString($state);
        $states = $this->app->make(BingAdsStateStoreInterface::class);

        $this->assertTrue($states->consume($state));
        $this->assertFalse($states->consume($state));
    }

    #[Test]
    public function each_run_prints_a_new_state(): void
    {
        $this->assertNotSame($this->consentQuery()['state'] ?? null, $this->consentQuery()['state'] ?? null);
    }

    #[Test]
    public function an_unreachable_state_store_fails_with_a_hint(): void
    {
        $states = Mockery::mock(BingAdsStateStoreInterface::class);
        $states->shouldReceive('issue')->andThrow(new ExternalServiceUnavailableException('Bing Ads state store'));
        $this->app->instance(BingAdsStateStoreInterface::class, $states);

        $this->artisan('bingads:connect')
            ->expectsOutputToContain('CACHE_STORE')
            ->assertFailed();
    }

    #[Test]
    public function a_rejected_state_write_fails_with_a_hint(): void
    {
        $cache = Mockery::mock(Repository::class);
        $cache->shouldReceive('put')->andReturnFalse();
        $this->app->instance(Repository::class, $cache);

        $this->artisan('bingads:connect')
            ->expectsOutputToContain('CACHE_STORE')
            ->assertFailed();
    }

    #[Test]
    public function the_cache_key_holds_a_digest_of_the_state_not_the_state(): void
    {
        $state = $this->consentQuery()['state'] ?? null;
        $this->assertIsString($state);

        $this->assertFalse(\cache()->has('bingads:oauth-state:Sandbox:' . $state));
        $this->assertTrue(\cache()->has('bingads:oauth-state:Sandbox:' . \hash('sha256', $state)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function consentQuery(): array
    {
        $exit = Artisan::call('bingads:connect');
        $url = \array_find(\explode("\n", Artisan::output()), static fn(string $l): bool => \str_starts_with($l, BingAdsConfig::AUTHORIZE_URL . '?'));

        $this->assertSame(0, $exit);
        $this->assertIsString($url);
        \parse_str((string) \parse_url($url, \PHP_URL_QUERY), $query);

        return $query;
    }
}
