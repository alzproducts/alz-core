<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Queries;

final readonly class QuerySafeEmailParams
{
    private const string DOT_ATOM_EMAIL_PATTERN = '/^[A-Za-z0-9!#$%&\'*+\/=?^_`{|}~.-]+@[A-Za-z0-9.-]+$/D';

    private function __construct(
        public string $value,
    ) {}

    public static function tryFrom(string $email): ?self
    {
        return \preg_match(self::DOT_ATOM_EMAIL_PATTERN, $email) === 1 ? new self($email) : null;
    }
}
