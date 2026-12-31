<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use Symfony\Component\Yaml\Yaml;

final class ProdImageCacheCheck
{
    public const string PULL_REQUEST_WORKFLOW = '.github/workflows/ci.yml';

    public const string DEVELOP_WORKFLOW = '.github/workflows/prod-image-cache.yml';

    /**
     * @return list<string>
     */
    public static function violations(string $pullRequestYaml, string $developYaml): array
    {
        $read = self::scope($pullRequestYaml, 'prod-image', 'cache-from');
        $written = self::scope($developYaml, 'build', 'cache-to');

        return $read !== null && $read === $written
            ? []
            : [\sprintf('pull requests read cache scope %s, the develop build writes %s', $read ?? 'none', $written ?? 'none')];
    }

    private static function scope(string $workflowYaml, string $job, string $input): ?string
    {
        /** @var array{jobs?: array<string, array{steps?: list<array{with?: array<string, scalar>}>}>} $workflow */
        $workflow = Yaml::parse($workflowYaml);

        foreach ($workflow['jobs'][$job]['steps'] ?? [] as $step) {
            if (\preg_match('/(?:^|,)scope=([^,\s]+)/', (string) ($step['with'][$input] ?? ''), $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }
}
