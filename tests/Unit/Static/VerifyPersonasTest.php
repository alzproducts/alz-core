<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;
use Tests\Unit\Static\Support\TrackedFiles;

/**
 * The verify stack's persona step writes an auth.users row per bypass persona, in own-Postgres mode only.
 */
#[CoversNothing]
#[Group('repo-static')]
final class VerifyPersonasTest extends TestCase
{
    private const string COMPOSE = '.agents/skills/verify/compose.yaml';

    private const string CALLER_OVERLAY = '.agents/skills/verify/compose.caller-supabase.yaml';

    #[Test]
    public function the_step_writes_each_configured_persona_id_under_its_test_email(): void
    {
        /** @var array<string, array{user_id: string}> $personas */
        $personas = \config('local-development.test_user_personas');
        $expected = \array_map(static fn(array $persona): string => $persona['user_id'], $personas);
        \ksort($expected);

        $command = self::services(self::COMPOSE)['personas']['command'] ?? null;
        $this->assertIsArray($command);
        $sql = \implode("\n", \array_map(\strval(...), $command));
        \preg_match_all("/\\('([0-9a-f-]{36})', '([^']+)'/", $sql, $rows, \PREG_SET_ORDER);
        $written = [];
        foreach ($rows as $row) {
            $written[$row[2]] = $row[1];
        }
        \ksort($written);

        $this->assertSame($expected, $written);
    }

    #[Test]
    public function the_step_carries_only_the_own_postgres_profile_in_the_caller_model(): void
    {
        $personas = self::callerModel()['personas'] ?? [];

        $this->assertSame(['own-postgres'], $personas['profiles'] ?? null);
    }

    #[Test]
    public function app_and_worker_do_not_wait_on_the_step_in_the_caller_model(): void
    {
        $closure = self::dependencyClosure(self::callerModel(), ['app', 'worker']);

        $this->assertContains('seed', $closure);
        $this->assertNotContains('personas', $closure);
    }

    #[Test]
    public function app_and_worker_wait_on_the_step_in_the_own_postgres_model(): void
    {
        $closure = self::dependencyClosure(self::services(self::COMPOSE), ['app', 'worker']);

        $this->assertContains('personas', $closure);
    }

    /**
     * compose.yaml with the caller overlay merged by Compose's rules for the keys asserted here: depends_on maps merge
     * unless the overlay tags them !override or !reset, and profiles sequences are unioned.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function callerModel(): array
    {
        $model = self::services(self::COMPOSE);
        foreach (self::services(self::CALLER_OVERLAY) as $name => $overlay) {
            $base = $model[$name] ?? [];
            $merged = \array_merge($base, $overlay);
            $merged['depends_on'] = self::mergeDependsOn($base['depends_on'] ?? [], $overlay['depends_on'] ?? []);
            $merged['profiles'] = \array_values(\array_unique([...(array) ($base['profiles'] ?? []), ...(array) ($overlay['profiles'] ?? [])]));
            $model[$name] = $merged;
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private static function mergeDependsOn(mixed $base, mixed $overlay): array
    {
        if ($overlay instanceof TaggedValue) {
            return $overlay->getTag() === 'override' ? self::dependsOnMap($overlay->getValue()) : [];
        }

        return \array_merge(self::dependsOnMap($base), self::dependsOnMap($overlay));
    }

    /**
     * @return array<string, mixed>
     */
    private static function dependsOnMap(mixed $dependsOn): array
    {
        if (!\is_array($dependsOn)) {
            return [];
        }

        return \array_is_list($dependsOn) ? \array_fill_keys(\array_map(\strval(...), $dependsOn), []) : $dependsOn;
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param list<string> $roots
     *
     * @return list<string> every service the roots transitively depend on
     */
    private static function dependencyClosure(array $services, array $roots): array
    {
        $seen = [];
        $queue = $roots;
        while ($queue !== []) {
            $service = \array_shift($queue);
            foreach (\array_keys(self::dependsOnMap($services[$service]['depends_on'] ?? [])) as $dependency) {
                if (!isset($seen[$dependency])) {
                    $seen[$dependency] = true;
                    $queue[] = (string) $dependency;
                }
            }
        }

        return \array_map(\strval(...), \array_keys($seen));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function services(string $path): array
    {
        /** @var array{services: array<string, array<string, mixed>>} $compose */
        $compose = Yaml::parse(TrackedFiles::reader(\dirname(__DIR__, 3))($path), Yaml::PARSE_CUSTOM_TAGS);

        return $compose['services'];
    }
}
