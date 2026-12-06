<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Shopwired\Repositories\ProductUpsertDiagnostic;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProductUpsertDiagnostic::class)]
final class ProductUpsertDiagnosticTest extends TestCase
{
    #[Test]
    public function lock_stored_refuses_to_run_outside_a_transaction(): void
    {
        $this->expectException(LogicException::class);

        ProductUpsertDiagnostic::lockStored($this->app->make(DatabaseGateway::class)->connection(), 2147470001);
    }
}
