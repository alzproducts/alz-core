<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\BingAds;

use App\Infrastructure\BingAds\BingAdsPartialErrors;
use Microsoft\MsAds\Rest\Model\CampaignManagementService\BatchError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BingAdsPartialErrors::class)]
final class BingAdsPartialErrorsTest extends TestCase
{
    private const string ECHOED_EMAIL = 'jane.doe@example.com';

    #[Test]
    public function the_redacted_detail_lists_every_code_and_no_message(): void
    {
        $errors = new BingAdsPartialErrors([
            self::batchError(5614, 'Rejected ' . self::ECHOED_EMAIL),
            self::batchError(null, 'Second rejection'),
        ]);

        self::assertSame('Conversion rejected by Bing (codes: 5614, unknown)', $errors->redactedDetail());
    }

    #[Test]
    public function the_log_context_keeps_every_code_and_message(): void
    {
        $errors = new BingAdsPartialErrors([
            self::batchError(5614, 'Rejected ' . self::ECHOED_EMAIL),
            self::batchError(1234, null),
        ]);

        self::assertSame([
            'count' => 2,
            'codes' => [5614, 1234],
            'messages' => ['Rejected ' . self::ECHOED_EMAIL, null],
        ], $errors->logContext());
    }

    private static function batchError(?int $code, ?string $message): BatchError
    {
        $error = new BatchError()->setMessage($message);

        return $code === null ? $error : $error->setCode($code);
    }
}
