<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Octane;

use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class OctaneRequestSizeTest extends TestCase
{
    private const int MIB = 1024 * 1024;

    #[Test]
    public function swoole_accepts_request_bodies_up_to_25_mib(): void
    {
        $this->assertSame(25 * self::MIB, Config::array('octane.swoole.options')['package_max_length'] ?? null);
    }
}
