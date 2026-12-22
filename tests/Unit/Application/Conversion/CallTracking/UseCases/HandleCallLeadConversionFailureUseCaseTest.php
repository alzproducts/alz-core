<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\CallTracking\UseCases\HandleCallLeadConversionFailureUseCase;
use App\Application\Enums\ClaimedWrite;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(HandleCallLeadConversionFailureUseCase::class)]
final class HandleCallLeadConversionFailureUseCaseTest extends TestCase
{
    private const string VISIT_ID = 'visit-123';

    private const string ACTION_ID = '44444444-4444-4444-8444-444444444444';

    private const string CLAIM_TOKEN = '55555555-5555-4555-8555-555555555555';

    private const string FAILURE = 'Google Ads rejected the click ID';

    private const array CONTEXT = ['visit_id' => self::VISIT_ID, 'action_id' => self::ACTION_ID];

    private CallTrackingActionRepositoryInterface&MockInterface $actionRepository;

    private LoggerInterface&MockInterface $logger;

    private HandleCallLeadConversionFailureUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actionRepository = Mockery::mock(CallTrackingActionRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->allows('info');
        $this->useCase = new HandleCallLeadConversionFailureUseCase($this->actionRepository, $this->logger);
    }

    #[Test]
    public function fails_the_claimed_action_with_the_message_unchanged(): void
    {
        $this->actionRepository->expects('failClaim')
            ->with(self::ACTION_ID, self::CLAIM_TOKEN, self::FAILURE)
            ->andReturn(ClaimedWrite::Written);
        $this->logger->expects('error')
            ->with('Call lead conversion permanently failed', [...self::CONTEXT, 'exception' => self::FAILURE]);

        self::assertSame(ClaimedWrite::Written, $this->execute());
    }

    #[Test]
    public function a_lost_claim_is_logged_as_a_warning_not_a_permanent_failure(): void
    {
        $this->actionRepository->expects('failClaim')->andReturn(ClaimedWrite::ClaimLost);
        $this->logger->expects('warning')
            ->with('Call lead conversion action claim lost — failure not recorded', self::CONTEXT);
        $this->logger->shouldNotReceive('error');

        self::assertSame(ClaimedWrite::ClaimLost, $this->execute());
    }

    private function execute(): ClaimedWrite
    {
        return $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::CLAIM_TOKEN, self::FAILURE);
    }
}
