<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\CallTracking;

use App\Infrastructure\Jobs\CallTracking\ProcessInboundCallJob;
use Illuminate\Queue\NullQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProcessInboundCallJob::class)]
final class ProcessInboundCallJobTest extends TestCase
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

        $payload = $queue->payloadFor(new ProcessInboundCallJob(
            callSid: 'CA00000000000000000000000000000001',
            callerPhoneNumber: self::CALLER_PHONE,
            trackingNumberDialled: '+441632960001',
        ));

        self::assertStringNotContainsString(self::CALLER_PHONE, $payload);
        self::assertStringNotContainsString('447700900123', $payload);
    }
}
