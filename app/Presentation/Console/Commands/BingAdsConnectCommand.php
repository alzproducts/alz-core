<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands;

use App\Application\BingAds\UseCases\StartBingAdsConnectionUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Illuminate\Console\Command;

/**
 * ⚠️ PRODUCTION ONLY — run by a human in production: the consent replaces the stored Bing Ads refresh token.
 */
final class BingAdsConnectCommand extends Command
{
    protected $signature = 'bingads:connect';

    protected $description = 'Print the Microsoft consent URL that re-connects alz-core to the Bing Ads account';

    public function handle(StartBingAdsConnectionUseCase $useCase): int
    {
        try {
            $consent = $useCase->execute();
        } catch (ExternalServiceUnavailableException $e) {
            $this->error('Could not start the Bing Ads connection: ' . $e->getMessage());
            $this->line('  Check: the default cache store (CACHE_STORE) is reachable');

            return self::FAILURE;
        }

        $this->info('Open this URL within 10 minutes, sign in to Microsoft with the Bing Ads user and approve access:');
        $this->line($consent->url);
        $this->newLine();
        $this->line('The redirect URI must be registered on the Bing Ads app in Azure (App registrations → Authentication → Web):');
        $this->line('  ' . $consent->redirectUri);

        return self::SUCCESS;
    }
}
