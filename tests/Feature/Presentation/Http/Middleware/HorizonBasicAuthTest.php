<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Middleware;

use App\Presentation\Http\Middleware\HorizonBasicAuthMiddleware;
use App\Providers\RateLimitServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use LogicException;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(HorizonBasicAuthMiddleware::class)]
class HorizonBasicAuthTest extends TestCase
{
    private const string USER = 'test-user';

    private const string PASS = 'test-password';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/protected-route', static fn(): Response => \response('Success', 200))->middleware(HorizonBasicAuthMiddleware::class);
    }

    /** @return TestResponse<Response> */
    private function makeRequest(?string $user, ?string $pass): TestResponse
    {
        $headers = [];
        if (($user !== null) || ($pass !== null)) {
            $token = \base64_encode(($user ?? '') . ':' . ($pass ?? ''));
            $headers['Authorization'] = 'Basic ' . $token;
        }

        return $this->withHeaders($headers)->get('/_test/protected-route');
    }

    #[Test]
    public function allows_access_with_valid_credentials(): void
    {
        \config([
            'horizon.auth.username' => self::USER,
            'horizon.auth.password' => self::PASS,
        ]);

        $response = $this->makeRequest(self::USER, self::PASS);

        $response->assertOk();
        $response->assertSee('Success');
    }

    #[DataProvider('invalidCredentialsProvider')]
    #[Test]
    public function denies_access_with_invalid_credentials(
        ?string $providedUser,
        ?string $providedPass,
        string $description,
    ): void {
        \config([
            'horizon.auth.username' => self::USER,
            'horizon.auth.password' => self::PASS,
        ]);

        $response = $this->makeRequest($providedUser, $providedPass);

        $response->assertUnauthorized();
        $response->assertHeader('WWW-Authenticate', 'Basic realm="Horizon Dashboard"');
    }

    /** @return array<string, array{string|null, string|null, string}> */
    public static function invalidCredentialsProvider(): array
    {
        return [
            'incorrect password' => [self::USER, 'wrong-password', 'Correct user, wrong password'],
            'incorrect username' => ['wrong-user', self::PASS, 'Wrong user, correct password'],
            'null credentials' => [null, null, 'No credentials provided'],
            'empty string credentials' => ['', '', 'Empty string credentials'],
        ];
    }

    #[DataProvider('unconfiguredCredentialsProvider')]
    #[Test]
    public function aborts_with_500_if_credentials_are_not_configured(?string $user, ?string $pass): void
    {
        \config([
            'horizon.auth.username' => $user,
            'horizon.auth.password' => $pass,
        ]);

        $response = $this->makeRequest(self::USER, self::PASS);

        $response->assertInternalServerError();
    }

    /** @return array<string, array{string|null, string|null}> */
    public static function unconfiguredCredentialsProvider(): array
    {
        return [
            'null username' => [null, self::PASS],
            'empty string username' => ['', self::PASS],
            'null password' => [self::USER, null],
            'empty string password' => [self::USER, ''],
        ];
    }

    #[DataProvider('nonStringConfigValuesProvider')]
    #[Test]
    public function rejects_non_string_config_values(mixed $user, mixed $pass, string $description): void
    {
        \config([
            'horizon.auth.username' => $user,
            'horizon.auth.password' => $pass,
        ]);

        $response = $this->makeRequest(self::USER, self::PASS);

        $response->assertInternalServerError();
    }

    /** @return array<string, array{mixed, mixed, string}> */
    public static function nonStringConfigValuesProvider(): array
    {
        return [
            'integer zero username' => [0, self::PASS, 'Integer 0 is invalid - must be string'],
            'boolean false username' => [false, self::PASS, 'Boolean false is invalid - must be string'],
            'boolean true username' => [true, self::PASS, 'Boolean true is invalid - must be string'],
            'integer zero password' => [self::USER, 0, 'Integer 0 is invalid - must be string'],
            'boolean false password' => [self::USER, false, 'Boolean false is invalid - must be string'],
            'boolean true password' => [self::USER, true, 'Boolean true is invalid - must be string'],
        ];
    }

    #[Test]
    public function allows_access_with_falsy_zero_string_password(): void
    {
        $falsyPassword = '0';
        \config([
            'horizon.auth.username' => self::USER,
            'horizon.auth.password' => $falsyPassword,
        ]);

        $response = $this->makeRequest(self::USER, $falsyPassword);

        $response->assertOk();
    }

    #[Test]
    public function null_credentials_use_empty_string_fallback_in_hash_equals(): void
    {
        \config([
            'horizon.auth.username' => self::USER,
            'horizon.auth.password' => self::PASS,
        ]);

        $response = $this->get('/_test/protected-route');

        $response->assertUnauthorized();
        $response->assertHeader('WWW-Authenticate', 'Basic realm="Horizon Dashboard"');
    }

    #[Test]
    public function allows_access_with_special_characters_in_credentials(): void
    {
        $specialUser = 'user@name';
        $specialPass = 'p@s$w:o r d!';
        \config([
            'horizon.auth.username' => $specialUser,
            'horizon.auth.password' => $specialPass,
        ]);

        $response = $this->makeRequest($specialUser, $specialPass);

        $response->assertOk();
    }

    #[DataProvider('guardedRouteProvider')]
    #[Test]
    public function failed_logins_beyond_the_limit_from_one_ip_return_429(string $routeName): void
    {
        $path = $this->configureCredentials($routeName);

        for ($attempt = 1; $attempt <= RateLimitServiceProvider::HORIZON_AUTH_FAILURES_PER_MINUTE; ++$attempt) {
            $this->withBasicAuth(self::USER, 'wrong-password')->get($path)->assertUnauthorized();
        }

        $this->withBasicAuth(self::USER, 'wrong-password')->get($path)->assertTooManyRequests();
        $this->withBasicAuth(self::USER, self::PASS)->get($path)->assertTooManyRequests();
    }

    #[DataProvider('guardedRouteProvider')]
    #[Test]
    public function successful_logins_do_not_count_towards_the_failure_limit(string $routeName): void
    {
        $path = $this->configureCredentials($routeName);

        for ($attempt = 1; $attempt <= RateLimitServiceProvider::HORIZON_AUTH_FAILURES_PER_MINUTE + 1; ++$attempt) {
            $this->withBasicAuth(self::USER, self::PASS)->get($path)->assertOk();
        }

        $this->withBasicAuth(self::USER, 'wrong-password')->get($path)->assertUnauthorized();
    }

    #[DataProvider('guardedRouteProvider')]
    #[Test]
    public function each_failed_login_writes_one_security_log_entry_without_the_password(string $routeName): void
    {
        $path = $this->configureCredentials($routeName);
        $securityLogger = $this->spySecurityLog();
        $submittedPassword = 'guessed-p4ssw0rd';

        $this->withBasicAuth(self::USER, $submittedPassword)->get($path)->assertUnauthorized();
        $this->withBasicAuth(self::USER, $submittedPassword)->get($path)->assertUnauthorized();

        $securityLogger->shouldHaveReceived('warning')->twice()->with(
            'Horizon Basic Auth refused',
            Mockery::on(static fn(array $context): bool => $context === [
                'event' => 'horizon.basic_auth.failed',
                'path' => \mb_ltrim((string) \parse_url($path, \PHP_URL_PATH), '/'),
                'ip' => '127.0.0.1',
            ] && ! \str_contains((string) \json_encode($context), $submittedPassword)),
        );
    }

    #[DataProvider('guardedRouteProvider')]
    #[Test]
    public function correct_credentials_reach_the_page_and_log_no_failure(string $routeName): void
    {
        $path = $this->configureCredentials($routeName);
        $securityLogger = $this->spySecurityLog();

        $this->withBasicAuth(self::USER, self::PASS)->get($path)->assertOk();

        $securityLogger->shouldNotHaveReceived('warning');
    }

    /** @return array<string, array{string}> */
    public static function guardedRouteProvider(): array
    {
        return [
            'horizon dashboard' => ['horizon.index'],
            'queue health' => ['ops.queue-health'],
        ];
    }

    /** Returns the guarded route's URL, resolved so a custom HORIZON_PATH or HORIZON_DOMAIN still reaches it. */
    private function configureCredentials(string $routeName): string
    {
        \config([
            'horizon.auth.username' => self::USER,
            'horizon.auth.password' => self::PASS,
        ]);

        return \route($routeName);
    }

    private function spySecurityLog(): MockInterface
    {
        $securityLogger = Mockery::spy();
        Log::shouldReceive('channel')->andReturnUsing(
            static fn(?string $channel = null): MockInterface => $channel === 'security' ? $securityLogger : Mockery::spy(),
        );

        return $securityLogger;
    }

    #[Test]
    public function validates_response_type_from_next_handler(): void
    {
        \config([
            'horizon.auth.username' => self::USER,
            'horizon.auth.password' => self::PASS,
        ]);

        $middleware = new HorizonBasicAuthMiddleware();
        $request = Request::create('/_test', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Basic ' . \base64_encode(self::USER . ':' . self::PASS),
        ]);

        $next = static fn(Request $req): null => null;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Middleware pipeline must return Response instance');

        $middleware->handle($request, $next);
    }
}
