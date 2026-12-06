<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands\Dev;

use App\Presentation\Console\Commands\Dev\ProductsListSnapshotCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProductsListSnapshotCommand::class)]
final class ProductsListSnapshotCommandTest extends TestCase
{
    #[Test]
    public function it_fails_without_a_capture_label(): void
    {
        $this->artisan('dev:products-list-snapshot')
            ->expectsOutput('Pass --out=<label> to name the capture.')
            ->assertFailed();
    }

    #[Test]
    public function it_refuses_outside_a_local_seed_target(): void
    {
        $this->app->detectEnvironment(static fn(): string => 'production');

        $this->artisan('dev:products-list-snapshot', ['--out' => 'refused'])
            ->expectsOutput('Refusing to seed: the environment is not local or testing.')
            ->assertFailed();
    }
}
