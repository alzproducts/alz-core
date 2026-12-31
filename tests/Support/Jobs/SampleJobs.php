<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use BackedEnum;
use DateTimeImmutable;
use FilesystemIterator;
use Illuminate\Container\Container;
use Illuminate\Queue\NullQueue;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use SplFileInfo;
use UnitEnum;

/**
 * Builds every concrete job class with made-up constructor values, for tests of what all jobs share.
 */
final class SampleJobs
{
    private const string JOBS_DIR = __DIR__ . '/../../../app/Infrastructure/Jobs';

    /** @return iterable<string, array{class-string<AbstractJob>, AdPlatform}> */
    public static function all(): iterable
    {
        $root = (string) \realpath(self::JOBS_DIR);

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = 'App\\Infrastructure\\Jobs' . \str_replace('/', '\\', \mb_substr($file->getPathname(), \mb_strlen($root), -4));

            if (! \is_subclass_of($class, AbstractJob::class) || new ReflectionClass($class)->isAbstract()) {
                continue;
            }

            foreach (self::platforms($class) as $platform) {
                yield \class_basename($class) . ' ' . $platform->value => [$class, $platform];
            }
        }
    }

    /** @param class-string<AbstractJob> $class */
    public static function make(string $class, AdPlatform $platform = AdPlatform::Google): AbstractJob
    {
        $arguments = \array_map(
            static fn(ReflectionParameter $parameter): mixed => self::sample($parameter, $platform),
            new ReflectionClass($class)->getConstructor()?->getParameters() ?? [],
        );

        return new $class(...$arguments);
    }

    /** @return array<string, mixed> */
    public static function queuedPayload(AbstractJob $job): array
    {
        $queue = new class extends NullQueue {
            public function payloadFor(object $job): string
            {
                return $this->createPayload($job, 'default');
            }
        };
        $queue->setContainer(Container::getInstance());

        /** @var array<string, mixed> */
        return \json_decode($queue->payloadFor($job), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param class-string<AbstractJob> $class
     *
     * @return non-empty-list<AdPlatform>
     */
    private static function platforms(string $class): array
    {
        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ((string) $parameter->getType() === AdPlatform::class) {
                return AdPlatform::cases();
            }
        }

        return [AdPlatform::Google];
    }

    private static function sample(ReflectionParameter $parameter, AdPlatform $platform): mixed
    {
        $type = $parameter->getType();

        if ($type === null || $type->allowsNull()) {
            return null;
        }

        $name = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';

        return match (true) {
            $name === AdPlatform::class => $platform,
            $name === 'string' => 'sample',
            $name === 'int' => 1,
            $name === 'float' => 1.0,
            $name === 'array' => [],
            $name === DateTimeImmutable::class => new DateTimeImmutable('2026-01-02'),
            $name === IntId::class => IntId::from(1),
            $name === Guid::class => new Guid('00000000-0000-0000-0000-000000000001'),
            $name === Uuid::class => new Uuid('00000000-0000-7000-8000-000000000001'),
            \is_a($name, BackedEnum::class, true), \is_a($name, UnitEnum::class, true) => $name::cases()[0],
            // intentional: no test here reads these, and each would need its own valid values.
            default => new ReflectionClass($name)->newInstanceWithoutConstructor(),
        };
    }
}
