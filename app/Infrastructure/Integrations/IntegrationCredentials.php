<?php

declare(strict_types=1);

namespace App\Infrastructure\Integrations;

use App\Domain\Exceptions\InvalidConfigurationException;

/**
 * Secret credentials whose presence switches an integration on: all set binds the real client,
 * any blank switches it off outside production, for those in ALL by binding a stand-in.
 *
 * Stand-ins exist only where a queued local flow must finish; every other integration fails on use
 * when blank. Rejected: per-integration `*_LIVE` flags (an agent can flip them, and each is a route
 * to production), a stand-in per client interface, and nullable clients. `config/app.php` keeps
 * `production` as the `APP_ENV` default, because a mis-set environment outside production would
 * swallow contact forms silently.
 */
final class IntegrationCredentials
{
    public const array HELPSCOUT = [
        'helpscout.auth.appSecret' => 'HelpScout app secret (HELPSCOUT_APP_SECRET)',
    ];

    public const array SLACK = [
        'services.slack.notifications.bot_user_oauth_token' => 'Slack bot token (SLACK_BOT_USER_OAUTH_TOKEN)',
    ];

    public const array GOOGLE_ADS = [
        'google-ads.developer_token' => 'Google Ads developer token (GOOGLE_ADS_DEVELOPER_TOKEN)',
        'google-ads.client_secret' => 'Google Ads client secret (GOOGLE_ADS_CLIENT_SECRET)',
        'google-ads.refresh_token' => 'Google Ads refresh token (GOOGLE_ADS_REFRESH_TOKEN)',
    ];

    public const array BING_ADS = [
        'bing-ads.client_secret' => 'Bing Ads client secret (BING_ADS_CLIENT_SECRET)',
        'bing-ads.refresh_token' => 'Bing Ads refresh token (BING_ADS_REFRESH_TOKEN)',
        'bing-ads.developer_token' => 'Bing Ads developer token (BING_ADS_DEVELOPER_TOKEN)',
    ];

    public const array ALL = [...self::HELPSCOUT, ...self::SLACK, ...self::GOOGLE_ADS, ...self::BING_ADS];

    /**
     * intentional: not in ALL, as QuickBooks has no stand-in and production boots without it. Its catch-up job
     * reads this to skip outside production.
     */
    public const array QUICKBOOKS = [
        'quickbooks.client_secret' => 'QuickBooks client secret (QUICKBOOKS_CLIENT_SECRET)',
    ];

    /**
     * Whether every credential is set. A blank one in production throws instead, because the boot
     * check is skipped under CI and a binding must never pick a stand-in there.
     *
     * @param array<string, string> $credentials config key => description
     *
     * @throws InvalidConfigurationException
     */
    public static function areSet(array $credentials): bool
    {
        $blankKey = \array_find_key($credentials, static fn(string $description, string $key): bool => self::isBlank(\config()->get($key)));

        if ($blankKey === null) {
            return true;
        }

        if (\app()->environment('production')) {
            throw new InvalidConfigurationException($blankKey, "{$credentials[$blankKey]} is blank; production never binds a stand-in.");
        }

        return false;
    }

    private static function isBlank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === false;
    }
}
