<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Webmozart\Assert\Assert;

/**
 * The keys tokens are signed with. Only the ES256 keys named in KIDS are published.
 */
final readonly class SignInKeys
{
    public const array KIDS = ['0b5d8e0c-6f3b-4c57-9d6e-2f1a7c3e9b10', '42', 'staff key/2'];

    /**
     * @param list<OpenSSLAsymmetricKey> $published in the order of KIDS
     */
    private function __construct(
        private array $published,
        private OpenSSLAsymmetricKey $unpublished,
        private OpenSSLAsymmetricKey $es384,
        private OpenSSLAsymmetricKey $rs256,
    ) {}

    public static function generate(): self
    {
        return new self(
            \array_map(static fn(): OpenSSLAsymmetricKey => self::ellipticKey('prime256v1'), self::KIDS),
            self::ellipticKey('prime256v1'),
            self::ellipticKey('secp384r1'),
            self::newKey(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]),
        );
    }

    public function publishedKeySet(): string
    {
        return JWT::jsonEncode(['keys' => \array_map(self::jwk(...), $this->published, self::KIDS)]);
    }

    public function sign(string $text, string $algorithm, int $keyIndex): string
    {
        return match ($algorithm) {
            'none' => '',
            'HS256' => JWT::sign($text, $this->publicPem($keyIndex), 'HS256'),
            'ES384' => JWT::sign($text, $this->es384, 'ES384'),
            'RS256' => JWT::sign($text, $this->rs256, 'RS256'),
            default => JWT::sign($text, Pick::from($this->published, $keyIndex), 'ES256'),
        };
    }

    public function signUnpublished(string $text): string
    {
        return JWT::sign($text, $this->unpublished, 'ES256');
    }

    private function publicPem(int $keyIndex): string
    {
        return self::publicPart(Pick::from($this->published, $keyIndex))['pem'];
    }

    /**
     * @return array<string, string>
     */
    private static function jwk(OpenSSLAsymmetricKey $key, string $kid): array
    {
        $public = self::publicPart($key);

        return [
            'kty' => 'EC',
            'crv' => 'P-256',
            'alg' => 'ES256',
            'use' => 'sig',
            'kid' => $kid,
            'x' => self::coordinate($public['x']),
            'y' => self::coordinate($public['y']),
        ];
    }

    private static function coordinate(string $bytes): string
    {
        return JWT::urlsafeB64Encode(\mb_str_pad($bytes, 32, "\0", STR_PAD_LEFT, '8bit'));
    }

    /**
     * @return array{pem: string, x: string, y: string}
     */
    private static function publicPart(OpenSSLAsymmetricKey $key): array
    {
        $details = \openssl_pkey_get_details($key);
        if (
            $details === false
            || !\is_string($details['key'] ?? null)
            || !\is_array($details['ec'] ?? null)
            || !\is_string($details['ec']['x'] ?? null)
            || !\is_string($details['ec']['y'] ?? null)
        ) {
            throw new RuntimeException('Failed to read the details of a P-256 key');
        }

        return ['pem' => $details['key'], 'x' => $details['ec']['x'], 'y' => $details['ec']['y']];
    }

    private static function ellipticKey(string $curve): OpenSSLAsymmetricKey
    {
        return self::newKey(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve]);
    }

    /**
     * @param array<string, int|string> $options
     */
    private static function newKey(array $options): OpenSSLAsymmetricKey
    {
        $key = \openssl_pkey_new($options);
        Assert::isInstanceOf($key, OpenSSLAsymmetricKey::class);

        return $key;
    }
}
