<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\Contracts\Conversion\GoogleAdsConversionProbeInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Presentation\Console\Traits\FormatsExceptionContextTrait;
use Illuminate\Console\Command;
use Throwable;

/**
 * ⚠️ PRODUCTION ONLY: This command talks to the LIVE Google Ads API using production
 * credentials. The canonical post-deploy usage is:
 *
 *   php artisan verify:googleads-conversions   (run by a human on the production worker)
 *
 * Sanctioned exception — running this locally before merge is explicitly allowed.
 * The request is `validate_only` and carries a fabricated gclid, so Google validates
 * and executes nothing in the Ads account, and the command writes nothing to any
 * database. The audit-trail rationale behind the production-only rule (local runs
 * recording history in the wrong database) therefore does not apply.
 */
final class VerifyGoogleAdsConversionCommand extends Command
{
    use FormatsExceptionContextTrait;

    private const array EXPECTED_REJECTION_CODES = ['UNPARSEABLE_GCLID', 'CLICK_NOT_FOUND'];

    private const string ALLOWLIST_MARKER = 'ALLOWLIST';

    protected $signature = 'verify:googleads-conversions
        {--dry-run : Build and display the probe payload without calling Google}';

    protected $description = 'Probe the Google Ads conversion upload path with a deliberately invalid validate-only conversion';

    public function handle(): int
    {
        if ($this->option('dry-run') === true) {
            return $this->displayDryRun();
        }

        $this->info('Probing Google Ads conversion upload (validate_only)...');

        return $this->runProbe();
    }

    private function runProbe(): int
    {
        try {
            \app(GoogleAdsConversionProbeInterface::class)->probeUpload();
        } catch (InvalidApiRequestException $e) {
            return $this->judgeRejection($e->detail);
        } catch (AuthenticationExpiredException $e) {
            return $this->judgeAuthenticationFailure($e->detail);
        } catch (ExternalServiceUnavailableException $e) {
            return $this->reportTransportFailure($e);
        } catch (InvalidConfigurationException $e) {
            return $this->reportConfigurationFailure($e);
        } catch (Throwable $e) {
            return $this->reportUnexpectedError($e);
        }

        return $this->reportUnexpectedAcceptance();
    }

    private function judgeRejection(string $detail): int
    {
        if (\str_contains($detail, self::ALLOWLIST_MARKER)) {
            return $this->reportAllowlistBlock($detail);
        }

        if (self::provesExpectedRejection($detail)) {
            $this->info('PASS: Google structurally rejected the fabricated gclid — the V25 upload round-trip works.');
            $this->line('  Detail: ' . $detail);

            return self::SUCCESS;
        }

        $this->error('FAIL: Google was reached, but rejected the conversion payload for another reason.');
        $this->line('  Detail: ' . $detail);
        $this->line('  Check: the upload path has a real defect (stale GOOGLE_ADS_LEAD_CONVERSION_ID or invalid user identifier) — fix before merge');

        return self::FAILURE;
    }

    private function judgeAuthenticationFailure(string $detail): int
    {
        if (\str_contains($detail, self::ALLOWLIST_MARKER)) {
            return $this->reportAllowlistBlock($detail);
        }

        $this->error('FAIL: Google rejected our credentials.');
        $this->line('  Detail: ' . $detail);
        $this->line('  Check: Google Ads OAuth credentials and refresh token');

        return self::FAILURE;
    }

    private function reportAllowlistBlock(string $detail): int
    {
        $this->error('INCONCLUSIVE: Google blocked the upload on offline-conversion allowlisting, so the payload was never validated.');
        $this->line('  Detail: ' . $detail);
        $this->line('  Check: escalate before merging — an account-access policy block is not evidence about V25');

        return self::FAILURE;
    }

    private function reportTransportFailure(ExternalServiceUnavailableException $e): int
    {
        $this->error('INCONCLUSIVE: the probe returned no graded rejection.');
        $this->line('  Detail: ' . ($e->getPrevious()?->getMessage() ?? 'no underlying message available'));
        $this->line('  Check: a Google-side validation message above means the V25 round-trip worked — inspect manually; a timeout or unavailable message is a genuine connectivity failure');

        return self::FAILURE;
    }

    private function reportConfigurationFailure(InvalidConfigurationException $e): int
    {
        $this->error('FAIL: Google Ads configuration is missing or invalid — the probe never left the process.');
        $this->line('  Missing or invalid: ' . $e->configKey);
        $this->line('  Check: the five base GOOGLE_ADS_* vars plus GOOGLE_ADS_LEAD_CONVERSION_ID and GOOGLE_ADS_QUOTE_CONVERSION_ID in .env');

        return self::FAILURE;
    }

    private function reportUnexpectedAcceptance(): int
    {
        $this->error('FAIL: Google validation unexpectedly accepted the probe — inspect.');
        $this->line('  Nothing was executed (validate_only), but the probe proved nothing about the V25 upload path.');
        $this->line('  Check: Google accepted an unparseable gclid — verify the conversion action in the Ads UI manually before merging');

        return self::FAILURE;
    }

    private function reportUnexpectedError(Throwable $e): int
    {
        $this->error('FAIL: ' . self::formatError($e));
        $this->line('  Check: an unclassified failure — inspect the message above and storage/logs/laravel.log; the V25 round-trip is unproven');

        return self::FAILURE;
    }

    private function displayDryRun(): int
    {
        $this->info('Dry run — no Google Ads API call will be made.');
        $this->line('  Target: the Google Ads lead conversion action (GOOGLE_ADS_LEAD_CONVERSION_ID) on the configured customer');
        $this->line('  Request: UploadClickConversions with partial_failure and validate_only both set');
        $this->line('  Gclid: ' . GoogleAdsConversionProbeInterface::PROBE_GCLID . ' (fabricated — Google must reject it)');
        $this->line('  User identifier: the SHA-256 hash of a reserved .example email address');
        $this->line('  Effect: Google validates only — nothing is executed in the Ads account and nothing is written to our database');

        return self::SUCCESS;
    }

    private static function provesExpectedRejection(string $detail): bool
    {
        $codes = self::trailingRejectionCodeGroup($detail);

        if ($codes === null) {
            return self::proseWithoutCodeGroupMentionsExpectedRejection($detail);
        }

        return $codes !== [] && \array_all(
            $codes,
            static fn(string $code): bool => \in_array($code, self::EXPECTED_REJECTION_CODES, true),
        );
    }

    /**
     * @return list<string>|null
     */
    private static function trailingRejectionCodeGroup(string $detail): ?array
    {
        if (\preg_match('/\[([^\[\]]*)\]$/', $detail, $matches) !== 1) {
            return null;
        }

        $codes = \array_map(
            static fn(string $code): string => \mb_trim($code),
            \explode(',', $matches[1]),
        );

        return \array_values(\array_filter($codes, static fn(string $code): bool => $code !== ''));
    }

    private static function proseWithoutCodeGroupMentionsExpectedRejection(string $detail): bool
    {
        return \array_any(
            self::EXPECTED_REJECTION_CODES,
            static fn(string $code): bool => \str_contains($detail, $code),
        );
    }
}
