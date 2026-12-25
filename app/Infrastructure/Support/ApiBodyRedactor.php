<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use JsonException;

/**
 * Turns the body of an API request or response into log text with personal data and secrets blanked.
 */
final readonly class ApiBodyRedactor
{
    public const string REDACTED = '[REDACTED]';

    public const int MAX_LENGTH = 1000;

    /** Singular words: a plural, a leading word (`billing_email`) and a trailing number (`address2`) match too. */
    private const array DEFAULT_FIELDS = [
        'email', 'email address',
        'phone', 'phone number', 'telephone', 'telephone number', 'mobile', 'mobile number',
        'first name', 'last name', 'full name',
        'company', 'company name',
        'address', 'address line', 'town', 'city', 'county', 'postcode', 'post code',
        'comment', 'note',
        'card number', 'password', 'token',
    ];

    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /** @var non-empty-string */
    private string $listedFields;

    /**
     * @param list<string> $extraFields Lower-case names, words separated by spaces
     */
    public function __construct(array $extraFields = [])
    {
        $names = \array_map(
            static fn(string $field): string => \str_replace(' ', '_?', \preg_quote($field, '/')),
            [...self::DEFAULT_FIELDS, ...$extraFields],
        );

        $this->listedFields = '/(?:^|_)(?:' . \implode('|', $names) . ')(?:e?s)?_?\d*$/';
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function redactData(array $data): string
    {
        try {
            return $this->redactText(\json_encode($data, self::JSON_FLAGS));
        } catch (JsonException) {
            return '[unserializable data]';
        }
    }

    public function redactText(string $body): string
    {
        // intentional: cut last, as a cut body is no longer valid JSON and its fields can't be found.
        return self::isUnreadableJson($body) ? '[unreadable JSON]' : self::cut($this->redactJson($body));
    }

    private static function isUnreadableJson(string $body): bool
    {
        return \preg_match('/^(?:\xEF\xBB\xBF)?\s*[{\[]/', $body) === 1 && ! \is_array(self::decode($body));
    }

    private static function decode(string $text): mixed
    {
        return \json_decode($text, true, flags: JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Returns text that holds no JSON object or list, or no listed field, unchanged.
     */
    private function redactJson(string $text): string
    {
        $decoded = self::decode($text);

        if (! \is_array($decoded)) {
            return $text;
        }

        $redacted = $this->redactValues($decoded);

        try {
            return $redacted === $decoded ? $text : \json_encode($redacted, self::JSON_FLAGS);
        } catch (JsonException) {
            return self::REDACTED;
        }
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function redactValues(array $values): array
    {
        $redacted = [];

        foreach ($values as $key => $value) {
            $redacted[$key] = match (true) {
                $this->isListed((string) $key) => self::REDACTED,
                \is_array($value) => $this->redactValues($value),
                \is_string($value) => $this->redactJson($value),
                default => $value,
            };
        }

        return $redacted;
    }

    private function isListed(string $key): bool
    {
        $words = FieldNameWords::split($key);

        return $words === null || \preg_match($this->listedFields, $words) !== 0;
    }

    private static function cut(string $body): string
    {
        return \mb_strlen($body) <= self::MAX_LENGTH
            ? $body
            : \mb_substr($body, 0, self::MAX_LENGTH) . '...(truncated)';
    }
}
