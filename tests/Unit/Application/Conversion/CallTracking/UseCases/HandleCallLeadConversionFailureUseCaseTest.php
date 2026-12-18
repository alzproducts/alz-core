<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Contracts\ErrorReporterInterface;
use App\Application\Conversion\CallTracking\UseCases\HandleCallLeadConversionFailureUseCase;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(HandleCallLeadConversionFailureUseCase::class)]
final class HandleCallLeadConversionFailureUseCaseTest extends TestCase
{
    private const string VISIT_ID = 'visit-123';

    private const string ACTION_ID = '44444444-4444-4444-8444-444444444444';

    private const string FAILURE = 'Google Ads rejected the click ID';

    private const int ATTEMPTS = 5;

    private CallTrackingActionRepositoryInterface&MockInterface $actionRepository;

    private ErrorReporterInterface&MockInterface $errorReporter;

    private LoggerInterface&MockInterface $logger;

    private HandleCallLeadConversionFailureUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actionRepository = Mockery::mock(CallTrackingActionRepositoryInterface::class);
        $this->errorReporter = Mockery::mock(ErrorReporterInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);

        $this->useCase = new HandleCallLeadConversionFailureUseCase(
            $this->actionRepository,
            $this->errorReporter,
            $this->logger,
        );
    }

    #[Test]
    public function marks_the_action_failed_with_the_attempt_count_and_original_error(): void
    {
        $this->logger->expects('info')->with('Handling call lead conversion failure', [
            'visit_id' => self::VISIT_ID,
            'action_id' => self::ACTION_ID,
            'attempts' => self::ATTEMPTS,
        ]);
        $this->logger->expects('error')->with('Call lead conversion permanently failed', [
            'visit_id' => self::VISIT_ID,
            'action_id' => self::ACTION_ID,
            'exception' => self::FAILURE,
            'attempts' => self::ATTEMPTS,
        ]);
        $this->actionRepository->expects('markFailed')
            ->with(self::ACTION_ID, 'Retries exhausted after 5 attempts: Google Ads rejected the click ID');
        $this->errorReporter->shouldNotReceive('report');
        $this->logger->shouldNotReceive('critical');

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::FAILURE, self::ATTEMPTS);
    }

    #[Test]
    public function reports_and_swallows_a_failure_to_mark_the_action_failed(): void
    {
        $markFailedError = new RuntimeException('connection reset');
        $expectedContext = [
            'visit_id' => self::VISIT_ID,
            'action_id' => self::ACTION_ID,
            'attempts' => self::ATTEMPTS,
            'original_exception' => self::FAILURE,
            'mark_failed_exception' => RuntimeException::class,
            'mark_failed_message' => 'connection reset',
        ];

        $this->logger->allows('info');
        $this->logger->allows('error');
        $this->actionRepository->expects('markFailed')->andThrow($markFailedError);
        $this->logger->expects('critical')
            ->with('Failed to mark call lead conversion action as failed after exhaustion', $expectedContext);
        $this->errorReporter->expects('report')->with($markFailedError, $expectedContext);

        $this->useCase->execute(self::VISIT_ID, self::ACTION_ID, self::FAILURE, self::ATTEMPTS);
    }
}
