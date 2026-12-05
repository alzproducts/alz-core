<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Domain\Access\ValueObjects\AuthenticatedUser;
use RuntimeException;

final readonly class TestUserPersonaResolver
{
    /**
     * @param array<string, array{email: string|null, user_id: string, is_approved: bool, role_name: string|null, departments: list<string>|null}> $personas
     */
    public function __construct(
        private array $personas,
    ) {}

    public static function fromConfig(): self
    {
        /** @var array<string, array{email: string|null, user_id: string, is_approved: bool, role_name: string|null, departments: list<string>|null}>|null $personas */
        $personas = \config('local-development.test_user_personas');

        if (!\is_array($personas)) {
            return new self([]);
        }

        $normalizedPersonas = [];
        foreach ($personas as $testEmail => $persona) {
            $normalizedPersonas[\mb_strtolower($testEmail)] = $persona;
        }

        return new self($normalizedPersonas);
    }

    /**
     * @throws RuntimeException
     */
    public function resolve(string $testEmail): AuthenticatedUser
    {
        $persona = $this->findPersonaOrFail($testEmail);
        $resolvedEmail = self::validatePersonaEmail($persona['email'], $testEmail);

        return new AuthenticatedUser(
            id: $persona['user_id'],
            email: $resolvedEmail,
            isApproved: $persona['is_approved'],
            roleName: $persona['role_name'],
            departments: $persona['departments'],
        );
    }

    /**
     * @return array{email: string|null, user_id: string, is_approved: bool, role_name: string|null, departments: list<string>|null}
     *
     * @throws RuntimeException
     */
    private function findPersonaOrFail(string $testEmail): array
    {
        $normalizedEmail = \mb_strtolower($testEmail);

        if (!isset($this->personas[$normalizedEmail])) {
            throw new RuntimeException(
                "Test email '{$testEmail}' is not in the allow-list. "
                . 'Add it to config/local-development.php to use persona resolution.',
            );
        }

        return $this->personas[$normalizedEmail];
    }

    /**
     * @throws RuntimeException
     */
    private static function validatePersonaEmail(?string $email, string $testEmail): string
    {
        if ($email === null || $email === '') {
            throw new RuntimeException(
                "Persona email not configured for test user '{$testEmail}'. "
                . 'Check the env var in config/local-development.php is set.',
            );
        }

        return $email;
    }
}
