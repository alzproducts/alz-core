<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;
use Tests\Unit\Static\Support\TrackedFiles;

/**
 * The verify stack blanks the Slack credentials in every service that runs the app, so no run reaches a real workspace.
 */
#[CoversNothing]
#[Group('repo-static')]
final class VerifyComposeSlackTest extends TestCase
{
    #[Test]
    #[TestWith(['app'])]
    #[TestWith(['worker'])]
    #[TestWith(['seed'])]
    public function the_service_blanks_the_slack_credentials(string $service): void
    {
        /** @var array{services: array<string, array{environment?: array<string, mixed>}>} $compose */
        $compose = Yaml::parse(TrackedFiles::reader(\dirname(__DIR__, 3))('.agents/skills/verify/compose.yaml'));
        $environment = $compose['services'][$service]['environment'] ?? [];

        $this->assertArrayHasKey('SLACK_BOT_USER_OAUTH_TOKEN', $environment);
        $this->assertSame('', $environment['SLACK_BOT_USER_OAUTH_TOKEN']);
        $this->assertArrayHasKey('LOG_SLACK_WEBHOOK_URL', $environment);
        $this->assertSame('', $environment['LOG_SLACK_WEBHOOK_URL']);
    }
}
