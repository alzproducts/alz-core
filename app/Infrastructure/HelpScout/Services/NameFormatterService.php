<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Services;

use TheIconic\NameParser\Parser as NameParser;

final readonly class NameFormatterService
{
    private NameParser $parser;

    public function __construct()
    {
        $this->parser = new NameParser();
    }

    /**
     * @return array{firstName: string, lastName: string|null}
     */
    public function parse(string $fullName): array
    {
        $trimmed = \mb_trim($fullName);

        if ($trimmed === '') {
            return ['firstName' => '', 'lastName' => null];
        }

        $parsed = $this->parser->parse($trimmed);

        return self::buildResult(
            $trimmed,
            \mb_trim($parsed->getFirstname()),
            \mb_trim($parsed->getMiddlename()),
            \mb_trim($parsed->getLastname()),
        );
    }

    /**
     * @return array{firstName: string, lastName: string|null}
     */
    private static function buildResult(string $fallback, string $firstName, string $middleName, string $lastName): array
    {
        if ($firstName === '' && $lastName === '') {
            return ['firstName' => $fallback, 'lastName' => null];
        }

        return [
            'firstName' => $firstName,
            'lastName' => self::resolveLastName($lastName, $middleName),
        ];
    }

    private static function resolveLastName(string $lastName, string $middleName): ?string
    {
        if ($middleName !== '' && $lastName !== '') {
            return $middleName . ' ' . $lastName;
        }

        if ($middleName !== '') {
            return $middleName;
        }

        return $lastName !== '' ? $lastName : null;
    }

    public function getFirstName(string $fullName): string
    {
        return $this->parse($fullName)['firstName'];
    }

    public function getLastName(string $fullName): ?string
    {
        return $this->parse($fullName)['lastName'];
    }
}
