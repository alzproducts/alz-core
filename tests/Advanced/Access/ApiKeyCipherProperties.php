<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Infrastructure\Access\OpensslApiKeyCipher;
use Eris\Generators;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class ApiKeyCipherProperties extends AbstractPropertyTestCase
{
    private OpensslApiKeyCipher $cipher;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Log::swap(new NullLogger());
        $this->cipher = new OpensslApiKeyCipher(\str_repeat('0123456789abcdef', 4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        parent::tearDown();
    }

    #[Test]
    public function decrypt_returns_the_key_that_was_encrypted(): void
    {
        $this->property(
            function (string $key): void {
                $token = new ApiKeyToken("k{$key}");

                self::assertSame($token->value, $this->cipher->decrypt($this->cipher->encrypt($token))->value);
            },
            Generators::string(),
        );
    }

    #[Test]
    public function a_changed_character_anywhere_is_reported_as_a_corrupt_key(): void
    {
        // intentional: one fixed envelope, since encrypt() draws a random IV that a replay could not repeat.
        $envelope = '000102030405060708090a0b:' . $this->tagAndCiphertext();

        $this->property(
            function (int $position, string $replacement) use ($envelope): void {
                $position %= \mb_strlen($envelope);
                $damaged = \substr_replace($envelope, $replacement, $position, 1);

                $this->assertCorrupt($damaged, isUnchanged: \strcasecmp($damaged, $envelope) === 0);
            },
            WholeNumber::between(0, 10_000),
            Generators::elements('', '0', 'f', 'F', 'g', ':', ' ', "\0", '00', "\xff"),
        );
    }

    #[Test]
    public function any_other_text_is_reported_as_a_corrupt_key(): void
    {
        $part = Generators::oneOf(
            Generators::string(),
            Generators::map(static fn(int $length): string => \str_repeat('a', $length), WholeNumber::between(0, 300)),
        );

        $this->property(
            fn(string $iv, string $tag, string $data, string $separator) => $this->assertCorrupt($iv . $separator . $tag . $separator . $data),
            $part,
            $part,
            $part,
            Generators::elements(':', '', '::'),
        );
    }

    private function assertCorrupt(string $envelope, bool $isUnchanged = false): void
    {
        try {
            $this->cipher->decrypt($envelope);
            $isCorrupt = false;
        } catch (CorruptApiKeyException) {
            $isCorrupt = true;
        }

        self::assertSame(! $isUnchanged, $isCorrupt);
    }

    private function tagAndCiphertext(): string
    {
        $tag = '';
        $ciphertext = \openssl_encrypt(
            'a-stored-api-key',
            'aes-256-gcm',
            (string) \hex2bin(\str_repeat('0123456789abcdef', 4)),
            OPENSSL_RAW_DATA,
            (string) \hex2bin('000102030405060708090a0b'),
            $tag,
        );
        self::assertIsString($ciphertext);

        return \bin2hex($tag) . ':' . \bin2hex($ciphertext);
    }
}
