<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use Symfony\Component\Yaml\Yaml;

final class RepoStaticJobCheck
{
    public const string WORKFLOW = '.github/workflows/ci.yml';

    private const string GROUP = 'repo-static';

    private const string TEST_COMMAND = '/(?:vendor\/bin\/pest|make test)(?=\s|$)/';

    /**
     * @return list<string>
     */
    public static function violations(string $workflowYaml): array
    {
        $jobs = self::jobsRunningTheGroup($workflowYaml);

        return match (\count($jobs)) {
            0 => ['no CI job runs the repo-static group'],
            1 => [],
            default => ['more than one CI job runs the repo-static group: ' . \implode(', ', $jobs)],
        };
    }

    /**
     * @return list<string>
     */
    private static function jobsRunningTheGroup(string $workflowYaml): array
    {
        /** @var array{jobs?: array<string, array{steps?: list<array{run?: string}>}>} $workflow */
        $workflow = Yaml::parse($workflowYaml);
        $jobs = [];

        foreach ($workflow['jobs'] ?? [] as $name => $job) {
            $commands = \explode("\n", \implode("\n", \array_column($job['steps'] ?? [], 'run')));

            if (\array_any($commands, self::runsTheGroup(...))) {
                $jobs[] = $name;
            }
        }

        return $jobs;
    }

    private static function runsTheGroup(string $command): bool
    {
        if (\preg_match(self::TEST_COMMAND, $command) !== 1) {
            return false;
        }

        \preg_match_all('/--group[= ]([\w-]+)/', $command, $selected);
        \preg_match_all('/--exclude-group[= ]([\w-]+)/', $command, $excluded);

        return !\in_array(self::GROUP, $excluded[1], true)
            && ($selected[1] === [] || \in_array(self::GROUP, $selected[1], true));
    }
}
