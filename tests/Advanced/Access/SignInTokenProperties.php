<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use App\Domain\Access\ValueObjects\AccessTokenClaims;
use App\Infrastructure\Access\SupabaseJwtVerifier;
use Eris\Generator;
use Eris\Generators;
use Firebase\JWT\JWT;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Advanced\QuickBooksCustomers\OneAtATime;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

/**
 * Which sign-in tokens {@see SupabaseJwtVerifier} accepts. The rule has no answer for an expiry that is not a whole number or
 * is this very second, so no token has one.
 */
#[CoversNothing]
final class SignInTokenProperties extends AbstractPropertyTestCase
{
    private const int MOST_FAULTS = 3;

    private const int LONGEST_SECONDS = 1_000_000_000;

    private const int MANY = 1_000_000;

    private static SignInKeys $keys;

    private static string $publishedKeySet;

    private Application $application;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$keys = SignInKeys::generate();
        self::$publishedKeySet = self::$keys->publishedKeySet();
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->application = new Application(\dirname(__DIR__, 3));
        $this->application->instance('config', new Repository([
            'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]],
        ]));
        Log::swap(new NullLogger());
    }

    #[Override]
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Container::setInstance(null);
        parent::tearDown();
    }

    #[Test]
    public function a_token_with_no_fault_is_accepted(): void
    {
        $this->property(
            function (array $codes): void {
                /** @var array{int, int, int, int, int} $codes */
                self::assertNotNull($this->claimsOf(SignInToken::of($codes)->text(self::$keys, FaultList::none())));
            },
            self::tokenCodes(),
        );
    }

    #[Test]
    public function a_token_with_any_fault_is_refused(): void
    {
        $this->property(
            function (array $codes, int $count, array $faultCodes): void {
                /** @var array{int, int, int, int, int} $codes */
                /** @var list<array{int, int}> $faultCodes */
                $faults = FaultList::none()->with(TokenFault::cases(), \array_slice($faultCodes, 0, $count));

                self::assertNull($this->claimsOf(SignInToken::of($codes)->text(self::$keys, $faults)), "Accepted with {$faults->names()}");
            },
            self::tokenCodes(),
            WholeNumber::between(1, self::MOST_FAULTS),
            OneAtATime::times(self::MOST_FAULTS, self::faultCode()),
        );
    }

    #[Test]
    public function an_accepted_token_gives_back_the_claims_that_were_signed(): void
    {
        $this->property(
            function (array $codes): void {
                /** @var array{int, int, int, int, int} $codes */
                $token = SignInToken::of($codes);
                $claims = $this->claimsOf($token->text(self::$keys, FaultList::none()));

                self::assertSame($token->userId, $claims?->userId);
                self::assertSame($token->email, $claims->email);
                self::assertSame($token->aal, $claims->aal);
                self::assertSame($token->departments, $claims->departments);
            },
            self::tokenCodes(),
        );
    }

    #[Test]
    public function any_text_that_is_not_a_token_is_refused_as_an_invalid_token(): void
    {
        $goodHeader = JWT::urlsafeB64Encode(JWT::jsonEncode(['alg' => 'ES256', 'kid' => SignInKeys::KIDS[0]]));
        $part = Generators::oneOf(
            Generators::string(),
            Generators::map(JWT::urlsafeB64Encode(...), Generators::string()),
            Generators::elements(\array_map(JWT::urlsafeB64Encode(...), [
                '', '{}', '[]', 'null', '0', '"ES256"', '{"alg":', '{"alg":[]}', "{\"\xff\":1}", '{"\u0000":1}', \str_repeat('[', 600),
                "\0", \str_repeat("\0", 64), \str_repeat("\xff", 64), \str_repeat("\xff", 65),
            ])),
            Generators::elements("\xff", '=', ' '),
        );

        $this->property(
            function (string $first, string $second, string $third, string $separator): void {
                self::assertNull($this->claimsOf($first . $separator . $second . $separator . $third));
            },
            Generators::oneOf(Generators::constant($goodHeader), $part),
            $part,
            $part,
            Generators::elements('.', '.', '.', '', '..'),
        );
    }

    #[Test]
    public function a_token_with_a_bad_header_is_refused_without_a_key_fetch(): void
    {
        $this->property(
            function (array $codes, array $headerFault, int $count, array $otherFaults): void {
                /** @var array{int, int, int, int, int} $codes */
                /** @var array{int, int} $headerFault */
                /** @var list<array{int, int}> $otherFaults */
                $faults = FaultList::none()
                    ->with(TokenFault::ofABadHeader(), [$headerFault])
                    ->with(TokenFault::outsideTheHeader(), \array_slice($otherFaults, 0, $count));
                $check = $this->signInCheck();

                self::assertNull($check->claimsOf(SignInToken::of($codes)->text(self::$keys, $faults)), "Accepted with {$faults->names()}");
                self::assertSame(0, $check->fetches(), "Key set fetches with {$faults->names()}");
            },
            self::tokenCodes(),
            self::faultCode(),
            WholeNumber::between(0, 2),
            OneAtATime::times(2, self::faultCode()),
        );
    }

    /**
     * @return Generator<list<mixed>> the codes that SignInToken::of() reads
     */
    private static function tokenCodes(): Generator
    {
        return new OneAtATime(
            WholeNumber::between(0, \count(SignInKeys::KIDS) - 1),
            WholeNumber::between(0, self::LONGEST_SECONDS),
            WholeNumber::between(0, 15),
            WholeNumber::between(0, self::MANY),
            WholeNumber::between(0, self::MANY),
        );
    }

    /**
     * @return Generator<list<mixed>>
     */
    private static function faultCode(): Generator
    {
        return new OneAtATime(WholeNumber::between(0, self::MANY), WholeNumber::between(0, self::LONGEST_SECONDS));
    }

    private function claimsOf(string $token): ?AccessTokenClaims
    {
        return $this->signInCheck()->claimsOf($token);
    }

    private function signInCheck(): SignInCheck
    {
        return SignInCheck::over($this->application, self::$publishedKeySet);
    }
}
