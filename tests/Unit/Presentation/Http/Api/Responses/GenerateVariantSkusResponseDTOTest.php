<?php

declare(strict_types=1);

namespace Tests\Unit\Presentation\Http\Api\Responses;

use App\Application\Inventory\Results\GenerateVariantSkusResult;
use App\Presentation\Http\Api\Responses\GenerateVariantSkusResponseDTO;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(GenerateVariantSkusResponseDTO::class)]
final class GenerateVariantSkusResponseDTOTest extends TestCase
{
    #[Test]
    public function returns_207_when_every_variant_fails(): void
    {
        $this->assertSame(207, self::statusFor(created: 0, failed: 2));
    }

    #[Test]
    public function returns_207_when_some_variants_fail(): void
    {
        $this->assertSame(207, self::statusFor(created: 1, failed: 1));
    }

    #[Test]
    public function returns_200_when_no_variant_fails(): void
    {
        $this->assertSame(200, self::statusFor(created: 2, failed: 0));
    }

    private static function statusFor(int $created, int $failed): int
    {
        $result = new GenerateVariantSkusResult(total: 2, skipped: 0, created: $created, failed: $failed);

        return GenerateVariantSkusResponseDTO::fromResult($result)->toResponse(new Request())->getStatusCode();
    }
}
