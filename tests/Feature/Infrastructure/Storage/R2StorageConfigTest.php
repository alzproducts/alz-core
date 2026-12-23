<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Storage;

use App\Domain\Exceptions\InvalidConfigurationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Uri;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class R2StorageConfigTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'filesystems.disks.r2.key' => 'test-key',
            'filesystems.disks.r2.secret' => 'test-secret',
            'filesystems.disks.r2.bucket' => 'test-bucket',
            'filesystems.disks.r2.endpoint' => 'https://account.eu.r2.cloudflarestorage.com',
        ]);
    }

    #[Test]
    public function the_disk_signs_links_to_the_bucket_on_the_configured_endpoint(): void
    {
        $url = Uri::of(Storage::disk('r2')->temporaryUrl('masters/a.jpg', \now()->addMinute()));

        $this->assertSame('account.eu.r2.cloudflarestorage.com', $url->host());
        $this->assertSame('test-bucket/masters/a.jpg', $url->path());
        $this->assertMatchesRegularExpression('#^test-key/\d{8}/auto/s3/aws4_request$#', $url->query()->string('X-Amz-Credential')->toString());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function requiredSettings(): iterable
    {
        yield 'access key' => ['key', 'R2_ACCESS_KEY_ID'];
        yield 'secret key' => ['secret', 'R2_SECRET_ACCESS_KEY'];
        yield 'bucket' => ['bucket', 'R2_BUCKET'];
        yield 'endpoint' => ['endpoint', 'R2_ENDPOINT'];
    }

    #[Test]
    #[DataProvider('requiredSettings')]
    public function a_blank_setting_stops_the_disk_resolving(string $key, string $variable): void
    {
        \config(["filesystems.disks.r2.{$key}" => '']);

        try {
            Storage::disk('r2');
            $this->fail("The r2 disk resolved with a blank {$key}.");
        } catch (InvalidConfigurationException $e) {
            $this->assertSame("filesystems.disks.r2.{$key}", $e->configKey);
            $this->assertSame("{$variable} is blank", $e->detail);
        }
    }
}
