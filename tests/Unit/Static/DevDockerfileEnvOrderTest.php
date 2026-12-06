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
final class DevDockerfileEnvOrderTest extends TestCase
{
    #[Test]
    public function the_env_file_sets_a_non_production_app_env_before_artisan_first_boots(): void
    {
        $dockerfile = File::get(\base_path('Dockerfile.dev'));

        $envWritten = \mb_strpos($dockerfile, 'set_env APP_ENV local');
        $firstBoot = \mb_strpos($dockerfile, 'composer run-script post-autoload-dump');

        $this->assertNotFalse($envWritten, 'Dockerfile.dev must write APP_ENV=local into .env');
        $this->assertNotFalse($firstBoot, 'Dockerfile.dev no longer runs post-autoload-dump; update this test');
        $this->assertLessThan(
            $firstBoot,
            $envWritten,
            'post-autoload-dump boots the app; without .env APP_ENV defaults to production and AppServiceProvider refuses to boot',
        );
    }
}
