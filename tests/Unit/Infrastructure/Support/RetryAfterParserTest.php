<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Support;

use App\Infrastructure\Support\RetryAfterParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(RetryAfterParser::class)]
final class RetryAfterParserTest extends TestCase
{
    #[Test]
    #[DataProvider('invalidHeaderValuesProvider')]
    public function it_returns_null_for_invalid_null_or_empty_header_values(?string $headerValue): void
    {
        $this->assertNull(RetryAfterParser::parse($headerValue));
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function invalidHeaderValuesProvider(): array
    {
        return [
            'null value' => [null],
            'empty string' => [''],
            'whitespace string' => ['   '],
            'non-numeric, non-date string' => ['not-a-valid-header'],
            'completely unparseable string' => ['xyzzy-gibberish-999'],
            'malformed date format' => ['2023-10-26 12:00:00'],
        ];
    }

    #[Test]
    #[DataProvider('validNumericValuesProvider')]
    public function it_correctly_handles_numeric_delta_seconds_values(string $headerValue, int $expectedSeconds): void
    {
        $this->assertSame($expectedSeconds, RetryAfterParser::parse($headerValue));
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function validNumericValuesProvider(): array
    {
        return [
            'standard value' => ['60', 60],
            'large value within default cap' => ['250', 250],
            'minimum valid value' => ['1', 1],
            'float-like string truncates to integer' => ['120.7', 120],
        ];
    }

    #[Test]
    #[DataProvider('zeroOrNegativeValuesProvider')]
    public function it_returns_null_for_zero_or_negative_numeric_values(string $headerValue): void
    {
        $this->assertNull(RetryAfterParser::parse($headerValue));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function zeroOrNegativeValuesProvider(): array
    {
        return [
            'zero' => ['0'],
            'negative one' => ['-1'],
            'large negative' => ['-120'],
        ];
    }

    #[Test]
    public function it_caps_numeric_values_that_exceed_the_max_seconds_limit(): void
    {
        $maxSeconds = 60;

        $this->assertSame($maxSeconds, RetryAfterParser::parse('120', $maxSeconds));

        $this->assertSame(60, RetryAfterParser::parse('60', $maxSeconds));

        $this->assertSame($maxSeconds, RetryAfterParser::parse('61', $maxSeconds));

        $this->assertSame(30, RetryAfterParser::parse('30', $maxSeconds));
    }

    #[Test]
    public function it_uses_default_max_seconds_of_300(): void
    {
        $this->assertSame(300, RetryAfterParser::parse('5000'));

        $this->assertSame(300, RetryAfterParser::parse('300'));

        $this->assertSame(300, RetryAfterParser::parse('301'));

        $this->assertSame(299, RetryAfterParser::parse('299'));
    }

    #[Test]
    public function it_correctly_handles_valid_future_http_date_values(): void
    {
        $now = $this->freezeClock();

        $this->assertSame(120, RetryAfterParser::parse($now->addSeconds(120)->toRfc7231String()));
        $this->assertSame(300, RetryAfterParser::parse($now->addHour()->toRfc7231String()));
    }

    #[Test]
    public function it_returns_null_for_past_or_present_http_date_values(): void
    {
        $now = $this->freezeClock();

        $this->assertNull(RetryAfterParser::parse($now->toRfc7231String()));
        $this->assertNull(RetryAfterParser::parse($now->subSecond()->toRfc7231String()));
        $this->assertNull(RetryAfterParser::parse($now->subHour()->toRfc7231String()));
    }

    #[Test]
    public function it_caps_http_date_values_that_exceed_the_max_seconds_limit(): void
    {
        $now = $this->freezeClock();
        $maxSeconds = 60;

        $this->assertSame($maxSeconds, RetryAfterParser::parse($now->addSeconds(120)->toRfc7231String(), $maxSeconds));
        $this->assertSame($maxSeconds, RetryAfterParser::parse($now->addSeconds(61)->toRfc7231String(), $maxSeconds));
        $this->assertSame(60, RetryAfterParser::parse($now->addSeconds(60)->toRfc7231String(), $maxSeconds));
        $this->assertSame(59, RetryAfterParser::parse($now->addSeconds(59)->toRfc7231String(), $maxSeconds));
    }

    #[Test]
    public function it_does_not_cap_values_when_max_seconds_is_null(): void
    {
        $largeDelay = 9999;

        $this->assertSame($largeDelay, RetryAfterParser::parse((string) $largeDelay, null));

        $now = $this->freezeClock();
        $this->assertSame($largeDelay, RetryAfterParser::parse($now->addSeconds($largeDelay)->toRfc7231String(), null));
    }

    private function freezeClock(): CarbonImmutable
    {
        $now = CarbonImmutable::parse('2026-03-10 12:00:00', 'UTC');
        CarbonImmutable::setTestNow($now);

        return $now;
    }
}
