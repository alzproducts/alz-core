<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\RemoteStorageInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Storage\S3StorageClient;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class StorageServiceProvider extends ServiceProvider
{
    private const array S3_CREDENTIALS = [
        'key' => 'AWS_ACCESS_KEY_ID',
        'secret' => 'AWS_SECRET_ACCESS_KEY',
    ];

    private const array R2_SETTINGS = [
        'key' => 'R2_ACCESS_KEY_ID',
        'secret' => 'R2_SECRET_ACCESS_KEY',
        'bucket' => 'R2_BUCKET',
        'endpoint' => 'R2_ENDPOINT',
    ];

    #[Override]
    public function register(): void
    {
        $this->app->singleton(
            RemoteStorageInterface::class,
            static fn(Application $app): RemoteStorageInterface => self::createStorageClient($app),
        );

        $this->callAfterResolving('filesystem', static function (FilesystemManager $filesystems): void {
            // intentional: a named method, as extend() rebinds an inline closure's self to the FilesystemManager
            $filesystems->extend('r2', self::createR2Disk(...));
        });
    }

    private static function createStorageClient(Application $app): RemoteStorageInterface
    {
        $disk = self::remoteDisk();

        if (\config("filesystems.disks.{$disk}.driver") === 's3') {
            self::requireSettings($disk, self::S3_CREDENTIALS);
        }

        return new S3StorageClient(
            disk: $disk,
            filesystemFactory: $app->make(FilesystemFactory::class),
            logger: $app->make(LoggerInterface::class),
        );
    }

    private static function remoteDisk(): string
    {
        /** @var mixed $disk */
        $disk = \config('filesystems.remote');

        if (! \is_string($disk) || ($disk === '')) {
            throw new InvalidConfigurationException(
                'filesystems.remote',
                'Remote storage disk not configured',
            );
        }

        return $disk;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function createR2Disk(Application $app, array $config): Filesystem
    {
        self::requireSettings('r2', self::R2_SETTINGS);

        return $app->make(FilesystemManager::class)->createS3Driver($config);
    }

    /**
     * @param array<string, string> $settings disk config key => its environment variable
     */
    private static function requireSettings(string $disk, array $settings): void
    {
        foreach ($settings as $key => $variable) {
            // intentional: with a blank key the AWS SDK falls back to the machine's own AWS profile.
            if (\in_array(\config("filesystems.disks.{$disk}.{$key}"), [null, ''], true)) {
                throw new InvalidConfigurationException("filesystems.disks.{$disk}.{$key}", "{$variable} is blank");
            }
        }
    }
}
