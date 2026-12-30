<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use Firebase\JWT\JWT;

/**
 * One way a sign-in token breaks the rule. The detail picks among the variants of a fault.
 */
enum TokenFault
{
    case Hs256Algorithm;
    case NoneAlgorithm;
    case Es384Algorithm;
    case Rs256Algorithm;
    case LowerCaseAlgorithm;
    case NoAlgorithm;
    case NoKeyId;
    case NullKeyId;
    case EmptyKeyId;
    case KeyIdNotText;
    case UnknownKeyId;
    case KeyIdOfAnotherKey;
    case UnpublishedSigner;
    case NoExpiry;
    case NullExpiry;
    case PastExpiry;
    case NoIssuer;
    case NullIssuer;
    case OtherIssuer;
    case IssuerWithTrailingSlash;
    case IssuerInOtherCase;
    case NoAudience;
    case NullAudience;
    case OtherAudience;
    case AudienceListWithoutOurs;
    case ChangedHeader;
    case ChangedPayload;
    case ChangedSignature;
    case MissingPart;
    case ExtraPart;

    private const string BASE64URL = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';

    private const array KEY_IDS_NOT_TEXT = [42, 0, 4.2, true, false, [], ['42']];

    private const array OTHER_ISSUERS = [
        'https://other.supabase.co/auth/v1',
        'https://test.supabase.co.example.com/auth/v1',
        'http://test.supabase.co/auth/v1',
        'https://test.supabase.co',
        '',
    ];

    private const array OTHER_AUDIENCES = ['', 'anon', 'service_role', 'Authenticated', 'authenticated ', 'authenticated,anon'];

    private const array AUDIENCE_LISTS = [[], ['anon'], ['anon', 'service_role'], ['Authenticated'], [''], [true], [0]];

    /**
     * @return list<self> those that leave a header with no usable key id or another algorithm
     */
    public static function ofABadHeader(): array
    {
        return [
            self::Hs256Algorithm,
            self::NoneAlgorithm,
            self::Es384Algorithm,
            self::Rs256Algorithm,
            self::LowerCaseAlgorithm,
            self::NoAlgorithm,
            self::NoKeyId,
            self::NullKeyId,
            self::EmptyKeyId,
            self::KeyIdNotText,
        ];
    }

    /**
     * @return list<self> those that leave the header as it was
     */
    public static function outsideTheHeader(): array
    {
        return [
            self::UnpublishedSigner,
            self::NoExpiry,
            self::NullExpiry,
            self::PastExpiry,
            self::NoIssuer,
            self::NullIssuer,
            self::OtherIssuer,
            self::IssuerWithTrailingSlash,
            self::IssuerInOtherCase,
            self::NoAudience,
            self::NullAudience,
            self::OtherAudience,
            self::AudienceListWithoutOurs,
        ];
    }

    public function place(): FaultPlace
    {
        return match ($this) {
            self::Hs256Algorithm, self::NoneAlgorithm, self::Es384Algorithm, self::Rs256Algorithm,
            self::LowerCaseAlgorithm, self::NoAlgorithm => FaultPlace::Algorithm,
            self::NoKeyId, self::NullKeyId, self::EmptyKeyId, self::KeyIdNotText, self::UnknownKeyId,
            self::KeyIdOfAnotherKey => FaultPlace::KeyId,
            self::UnpublishedSigner => FaultPlace::Signer,
            self::NoExpiry, self::NullExpiry, self::PastExpiry => FaultPlace::Expiry,
            self::NoIssuer, self::NullIssuer, self::OtherIssuer, self::IssuerWithTrailingSlash,
            self::IssuerInOtherCase => FaultPlace::Issuer,
            self::NoAudience, self::NullAudience, self::OtherAudience, self::AudienceListWithoutOurs => FaultPlace::Audience,
            self::ChangedHeader, self::ChangedPayload, self::ChangedSignature, self::MissingPart, self::ExtraPart => FaultPlace::Text,
        };
    }

    public function leavesOut(): bool
    {
        return \in_array($this, [self::NoAlgorithm, self::NoKeyId, self::NoExpiry, self::NoIssuer, self::NoAudience], true);
    }

    /**
     * @return mixed what a header field or claim holds instead
     */
    public function valueFor(int $keyIndex, int $detail): mixed
    {
        return match ($this) {
            self::Hs256Algorithm => 'HS256',
            self::NoneAlgorithm => 'none',
            self::Es384Algorithm => 'ES384',
            self::Rs256Algorithm => 'RS256',
            self::LowerCaseAlgorithm => 'es256',
            self::EmptyKeyId => '',
            self::KeyIdNotText => Pick::from(self::KEY_IDS_NOT_TEXT, $detail),
            self::UnknownKeyId => "unknown-{$detail}",
            self::KeyIdOfAnotherKey => Pick::from(SignInKeys::KIDS, $keyIndex + 1 + $detail % (\count(SignInKeys::KIDS) - 1)),
            self::PastExpiry => \time() - SignInToken::secondsFromNow($detail),
            self::OtherIssuer => Pick::from(self::OTHER_ISSUERS, $detail),
            self::IssuerWithTrailingSlash => SignInCheck::ISSUER . '/',
            self::IssuerInOtherCase => self::withALetterInUpperCase(SignInCheck::ISSUER, $detail),
            self::OtherAudience => Pick::from(self::OTHER_AUDIENCES, $detail),
            self::AudienceListWithoutOurs => Pick::from(self::AUDIENCE_LISTS, $detail),
            self::NullKeyId, self::NullExpiry, self::NullIssuer, self::NullAudience,
            self::NoAlgorithm, self::NoKeyId, self::NoExpiry, self::NoIssuer, self::NoAudience,
            self::UnpublishedSigner, self::ChangedHeader, self::ChangedPayload, self::ChangedSignature, self::MissingPart, self::ExtraPart => null,
        };
    }

    /**
     * @param array{string, string, string} $parts
     */
    public function damage(array $parts, int $detail): string
    {
        return \implode('.', match ($this) {
            self::ChangedHeader => \array_replace($parts, [0 => self::withAChangedCharacter($parts[0], $detail)]),
            self::ChangedPayload => \array_replace($parts, [1 => self::withAChangedCharacter($parts[1], $detail)]),
            self::ChangedSignature => \array_replace($parts, [2 => self::withAChangedCharacter($parts[2], $detail)]),
            self::MissingPart => $detail % 4 === 3 ? [$parts[0]] : \array_diff_key($parts, [$detail % 4 => true]),
            self::ExtraPart => [...$parts, Pick::from(['', $parts[2], JWT::urlsafeB64Encode('{}')], $detail)],
            self::Hs256Algorithm, self::NoneAlgorithm, self::Es384Algorithm, self::Rs256Algorithm, self::LowerCaseAlgorithm,
            self::NoAlgorithm, self::NoKeyId, self::NullKeyId, self::EmptyKeyId, self::KeyIdNotText, self::UnknownKeyId,
            self::KeyIdOfAnotherKey, self::UnpublishedSigner, self::NoExpiry, self::NullExpiry, self::PastExpiry,
            self::NoIssuer, self::NullIssuer, self::OtherIssuer, self::IssuerWithTrailingSlash, self::IssuerInOtherCase,
            self::NoAudience, self::NullAudience, self::OtherAudience, self::AudienceListWithoutOurs => $parts,
        });
    }

    private static function withAChangedCharacter(string $part, int $detail): string
    {
        $places = \mb_strlen($part);
        if ($places === 0) {
            return 'A';
        }

        $place = $detail % $places;
        // intentional: the last character of a base64url text can carry unused low bits, so a step there skips over them.
        $step = $place === $places - 1 ? [1, 1, 16, 4][$places % 4] : 1;
        $shift = $step * (1 + \intdiv($detail, $places) % (\intdiv(64, $step) - 1));
        $changed = self::BASE64URL[((int) \mb_strpos(self::BASE64URL, $part[$place]) + $shift) % 64];

        return \substr_replace($part, $changed, $place, 1);
    }

    private static function withALetterInUpperCase(string $text, int $detail): string
    {
        $letters = \array_values(\array_filter(
            \range(0, \mb_strlen($text) - 1),
            static fn(int $place): bool => \ctype_lower($text[$place]),
        ));
        $place = Pick::from($letters, $detail);

        return \substr_replace($text, \mb_strtoupper($text[$place]), $place, 1);
    }
}
