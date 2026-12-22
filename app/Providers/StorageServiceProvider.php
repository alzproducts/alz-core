<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\RemoteStorageInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Storage\S3StorageClient;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class StorageServiceProvider extends ServiceProvider implements DeferrableProvider
{
    private const array S3_CREDENTIALS = [
        'key' => 'AWS_ACCESS_KEY_ID',
        'secret' => 'AWS_SECRET_ACCESS_KEY',
    ];

    #[Override]
    public function register(): void
    {
        $this->app->singleton(
            RemoteStorageInterface::class,
            static fn(Application $app): RemoteStorageInterface => self::createStorageClient($app),
        );
    }

    private static function createStorageClient(Application $app): RemoteStorageInterface
    {
        /** @var mixed $disk */
        $disk = \config('filesystems.remote');

        if (! \is_string($disk) || ($disk === '')) {
            throw new InvalidConfigurationException(
                'filesystems.remote',
                'Remote storage disk not configured',
            );
        }

        self::requireS3Credentials($disk);

        return new S3StorageClient(
            disk: $disk,
            filesystemFactory: $app->make(FilesystemFactory::class),
            logger: $app->make(LoggerInterface::class),
        );
    }

    private static function requireS3Credentials(string $disk): void
    {
        if (\config("filesystems.disks.{$disk}.driver") !== 's3') {
            return;
        }

        foreach (self::S3_CREDENTIALS as $key => $variable) {
            // intentional: with a blank key the AWS SDK falls back to the machine's own AWS profile.
            if (\in_array(\config("filesystems.disks.{$disk}.{$key}"), [null, ''], true)) {
                throw new InvalidConfigurationException("filesystems.disks.{$disk}.{$key}", "{$variable} is blank");
            }
        }
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [RemoteStorageInterface::class];
    }
}
