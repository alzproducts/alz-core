<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('repo-static')]
final class ProtobufExtensionPinTest extends TestCase
{
    #[Test]
    public function the_production_image_installs_the_protobuf_extension_at_the_locked_google_protobuf_version(): void
    {
        $this->assertSame(1, \preg_match('/pecl install protobuf-(\S+)/', File::get(\base_path('Dockerfile')), $pin), 'Dockerfile must pecl install a pinned protobuf extension');
        $this->assertSame(1, \preg_match('/docker-php-ext-enable protobuf\b/', File::get(\base_path('Dockerfile'))), 'Dockerfile must enable the protobuf extension');

        $this->assertSame(self::lockedGoogleProtobufVersion(), $pin[1], 'Bump the Dockerfile protobuf pin with composer.lock google/protobuf');
    }

    private static function lockedGoogleProtobufVersion(): string
    {
        /** @var array{packages: list<array{name: string, version: string}>} $lock */
        $lock = \json_decode(File::get(\base_path('composer.lock')), true, flags: \JSON_THROW_ON_ERROR);

        foreach ($lock['packages'] as $package) {
            if ($package['name'] === 'google/protobuf') {
                return \mb_ltrim($package['version'], 'v');
            }
        }

        self::fail('composer.lock no longer requires google/protobuf; drop the extension or this test');
    }
}
