<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\Conversion\CallTracking;

use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\Jobs\Conversion\CallTracking\ProcessCallLeadConversionJob;
use Illuminate\Queue\NullQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProcessCallLeadConversionJob::class)]
final class ProcessCallLeadConversionJobTest extends TestCase
{
    private const string CALLER_PHONE = '+447700900123';

    #[Test]
    public function the_queued_payload_does_not_expose_the_caller_phone(): void
    {
        $queue = new class extends NullQueue {
            public function payloadFor(object $job): string
            {
                return $this->createPayload($job, 'default');
            }
        };
        $queue->setContainer($this->app);

        $payload = $queue->payloadFor(new ProcessCallLeadConversionJob(
            visitId: '0193a3f0-0000-7000-8000-000000000001',
            actionId: '0193a3f0-0000-7000-8000-000000000002',
            callerPhone: self::CALLER_PHONE,
            platform: AdPlatform::Google,
        ));

        self::assertStringNotContainsString(self::CALLER_PHONE, $payload);
        self::assertStringNotContainsString('447700900123', $payload);
    }
}
