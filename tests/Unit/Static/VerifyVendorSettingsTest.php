<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class VerifyVendorSettingsTest extends TestCase
{
    private const string SETTINGS = '.agents/skills/verify/features/vendor-settings.txt';

    private const array OWN_CREDENTIALS = [
        'API_KEY_ENCRYPTION_SECRET',
        'APP_KEY',
        'AUTH_PASSWORD_BROKER',
        'AUTH_PASSWORD_RESET_TOKEN_TABLE',
        'AUTH_PASSWORD_TIMEOUT',
        'CUSTOMER_KEY_SECRET',
        'DB_PASSWORD',
        'DB_USERNAME',
        'HORIZON_PASSWORD',
        'LOG_SLACK_USERNAME',
        'MAIL_PASSWORD',
        'MAIL_USERNAME',
        'REDIS_PASSWORD',
        'REDIS_USERNAME',
        'SUPABASE_LOCAL_BYPASS_SECRET',
    ];

    #[Test]
    public function every_vendor_credential_config_reads_is_listed(): void
    {
        $root = \dirname(__DIR__, 3);
        $read = TrackedFiles::reader($root);
        \preg_match("/^CREDENTIAL_PATTERN='(.+)'$/m", $read('.agents/skills/verify/verify'), $pattern);
        $config = \implode("\n", \array_map($read, TrackedFiles::list($root, 'config/*.php')));
        \preg_match_all("/env\\(\\s*'([A-Z0-9_]+)'/", $config, $keys);
        $credentials = \array_filter($keys[1], static fn(string $key): bool => \preg_match("/{$pattern[1]}/", $key) === 1);
        \preg_match_all('/^([A-Z0-9_]+) (?:switch$|(?:setting|credential) \S+$)/m', $read(self::SETTINGS), $listed);

        $this->assertContains('SHOPWIRED_API_KEY', $credentials);
        $this->assertSame(
            [],
            \array_values(\array_unique(\array_diff($credentials, $listed[1], self::OWN_CREDENTIALS))),
            'Add each to ' . self::SETTINGS . ', or to OWN_CREDENTIALS when no vendor issued it.',
        );
    }
}
