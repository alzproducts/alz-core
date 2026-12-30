<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use Firebase\JWT\JWT;

/**
 * A sign-in token the rule accepts, before any fault.
 */
final readonly class SignInToken
{
    private const int A_MINUTE_AND_MORE = 70;

    /** Five minutes, an hour, a day, 30 days and about 32 years, in seconds. */
    private const array TIME_SPANS = [300, 3_600, 86_400, 2_592_000, 1_000_000_000];

    private const array DEPARTMENTS = ['Sales', 'Customer Services', 'Zoë’s team', 'a,b', '', '経理'];

    private const array OTHER_AUDIENCES = ['anon', 'service_role', 'Authenticated'];

    /**
     * @param list<string>|null $departments
     * @param string|list<string> $audience
     */
    private function __construct(
        private int $keyIndex,
        private int $secondsLeft,
        private string|array $audience,
        public string $userId,
        public string $email,
        public string $aal,
        public ?array $departments,
    ) {}

    /**
     * @param array{int, int, int, int, int} $codes
     */
    public static function of(array $codes): self
    {
        [$key, $expiry, $audience, $person, $departments] = $codes;

        return new self(
            $key % \count(SignInKeys::KIDS),
            self::secondsFromNow($expiry),
            self::audience($audience),
            self::userId($person),
            "staff.{$person}+sign-in@shop-{$person}.example.com",
            $person % 3 === 0 ? 'aal1' : 'aal2',
            $departments === 0 ? null : self::departments($departments),
        );
    }

    /**
     * @return int how far an expiry is from now: over a minute, and as often within minutes as within years
     */
    public static function secondsFromNow(int $code): int
    {
        return self::A_MINUTE_AND_MORE + \intdiv($code, \count(self::TIME_SPANS)) % Pick::from(self::TIME_SPANS, $code);
    }

    public function text(SignInKeys $keys, FaultList $faults): string
    {
        $header = $faults->change(['typ' => 'JWT', 'alg' => 'ES256', 'kid' => Pick::from(SignInKeys::KIDS, $this->keyIndex)], $this->keyIndex);
        $claims = $faults->change($this->claims(), $this->keyIndex);
        $algorithm = $header['alg'] ?? null;

        $headerPart = JWT::urlsafeB64Encode(JWT::jsonEncode($header));
        $payloadPart = JWT::urlsafeB64Encode(JWT::jsonEncode($claims));
        $signature = $faults->has(FaultPlace::Signer)
            ? $keys->signUnpublished("{$headerPart}.{$payloadPart}")
            : $keys->sign("{$headerPart}.{$payloadPart}", \is_string($algorithm) ? $algorithm : 'ES256', $this->keyIndex);

        return $faults->join([$headerPart, $payloadPart, JWT::urlsafeB64Encode($signature)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function claims(): array
    {
        $now = \time();

        return [
            'iss' => SignInCheck::ISSUER,
            'aud' => $this->audience,
            'iat' => $now - self::A_MINUTE_AND_MORE,
            'exp' => $now + $this->secondsLeft,
            'role' => 'authenticated',
            'sub' => $this->userId,
            'email' => $this->email,
            'aal' => $this->aal,
            ...($this->departments === null ? [] : ['app_metadata' => ['departments_summary' => $this->departments]]),
        ];
    }

    /**
     * @return string|list<string>
     */
    private static function audience(int $code): string|array
    {
        if ($code === 0) {
            return 'authenticated';
        }

        $others = \array_slice(self::OTHER_AUDIENCES, 0, $code % 4);
        $place = \intdiv($code, 4) % (\count($others) + 1);

        return [...\array_slice($others, 0, $place), 'authenticated', ...\array_slice($others, $place)];
    }

    private static function userId(int $person): string
    {
        $digits = \hash('xxh128', (string) $person);
        $id = \implode('-', [
            \mb_substr($digits, 0, 8),
            \mb_substr($digits, 8, 4),
            \mb_substr($digits, 12, 4),
            \mb_substr($digits, 16, 4),
            \mb_substr($digits, 20),
        ]);

        return $person % 2 === 0 ? $id : \mb_strtoupper($id);
    }

    /**
     * @return non-empty-list<string>
     */
    private static function departments(int $code): array
    {
        return \array_map(
            static fn(int $place): string => Pick::from(self::DEPARTMENTS, $code + $place),
            \range(0, $code % 4),
        );
    }
}
