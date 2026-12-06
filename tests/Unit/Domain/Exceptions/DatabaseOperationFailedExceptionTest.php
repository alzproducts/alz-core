<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Exceptions;

use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class DatabaseOperationFailedExceptionTest extends TestCase
{
    #[Test]
    public function it_formats_message_with_operation_and_reason(): void
    {
        $exception = new DatabaseOperationFailedException(
            operation: 'update',
            reason: 'Column not found',
        );

        $this->assertSame('Database operation failed', $exception->getMessage());
        $this->assertSame(['operation' => 'update', 'reason' => 'Column not found'], $exception->context());
    }
}
