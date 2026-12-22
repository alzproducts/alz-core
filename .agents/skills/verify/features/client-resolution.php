<?php

declare(strict_types=1);

/**
 * Resolves every App\ container binding with APP_ENV=local and blank vendor credentials, and prints one line per binding.
 * Usage: client-resolution.sh runs it in the app container, from the app's root, with every vendor credential blank.
 */

use App\Application\Contracts\ChatNotificationInterface;
use App\Application\Contracts\Conversion\GoogleAdsConversionProbeInterface;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\ProductSearchFeedProcessorInterface;
use App\Application\Contracts\QuickBooks\QuickBooksMappingCandidatesInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\Contracts\RemoteStorageInterface;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\BingAds\BingAdsConversionAdapter;
use App\Infrastructure\BingAds\BingAdsConversionService;
use App\Infrastructure\GoogleAds\GoogleAdsConversionAdapter;
use App\Infrastructure\GoogleAds\GoogleAdsConversionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

final class ClientNames
{
    // intentional: the only vendor fake that passes, as every ClickUp call takes a user's own key and the set-up holds none.
    public const string VENDOR_FAKE = 'clickup-fake';

    public const string PATTERN = '/(Client|ClientInterface|Transport|SessionManager)$/';

    /** @var list<class-string> */
    public const array OUTSIDE_THE_PATTERN = [
        AdPlatformAdapterResolverService::class,
        BingAdsConversionAdapter::class,
        BingAdsConversionService::class,
        ChatNotificationInterface::class,
        ContactConversationLookupInterface::class,
        GoogleAdsConversionAdapter::class,
        GoogleAdsConversionProbeInterface::class,
        GoogleAdsConversionService::class,
        ProductSearchFeedProcessorInterface::class,
        QuickBooksMappingCandidatesInterface::class,
        QuickBooksOrderPostingInterface::class,
        RemoteStorageInterface::class,
    ];

    /** @var list<string> */
    public const array FRAMEWORK_NAMESPACES = ['Illuminate\\', 'Laravel\\', 'Monolog\\', 'Symfony\\', 'Carbon\\', 'Closure', 'Sentry\\', 'Swoole\\'];
}

function isClient(string $abstract): bool
{
    return in_array($abstract, ClientNames::OUTSIDE_THE_PATTERN, true)
        || preg_match(ClientNames::PATTERN, $abstract) === 1;
}

/** A host inside the run (a one-label Compose service name or loopback) or one that can never resolve. */
function isLocalHost(string $host): bool
{
    return !str_contains($host, '.') || str_starts_with($host, '127.') || str_ends_with($host, '.invalid');
}

/** @return list<string> */
function hostsIn(mixed $value): array
{
    return is_string($value) && preg_match('#^(?:https?|tcp|ssl)://([^/:?]+)#i', $value, $match) === 1 ? [$match[1]] : [];
}

/**
 * @return list<mixed>
 *
 * @throws ReflectionException
 */
function propertyValues(object $holder): array
{
    $values = [];

    for ($class = new ReflectionObject($holder); $class !== false; $class = $class->getParentClass()) {
        foreach ($class->getProperties() as $property) {
            if (!$property->isStatic() && $property->isInitialized($holder)) {
                $values[] = $property->getValue($holder);
            }
        }
    }

    return $values;
}

/**
 * @return array{hosts: list<string>, standIns: list<string>} what the object and everything it holds would call
 *
 * @throws ReflectionException
 */
function inspect(object $root): array
{
    $hosts = $standIns = $seen = [];
    $queue = [$root];

    while ($queue !== []) {
        $value = array_pop($queue);
        $hosts = [...$hosts, ...hostsIn($value)];

        if (is_array($value)) {
            $queue = [...$queue, ...array_values($value)];
        } elseif (is_object($value) && !isset($seen[spl_object_id($value)]) && !isFramework($value::class)) {
            $seen[spl_object_id($value)] = $value;
            $queue = [...$queue, ...propertyValues($value)];
        }
    }

    foreach ($seen as $held) {
        if (str_contains($held::class, '\\StandIns\\')) {
            $standIns[] = $held::class;
        }
    }

    return ['hosts' => array_values(array_unique($hosts)), 'standIns' => $standIns];
}

function isFramework(string $class): bool
{
    return array_any(ClientNames::FRAMEWORK_NAMESPACES, static fn(string $prefix): bool => str_starts_with($class, $prefix));
}

function missingSetting(Throwable $error): ?string
{
    for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
        if ($cause instanceof InvalidConfigurationException) {
            return $cause->configKey;
        }
    }

    return null;
}

/**
 * @return array{bool, string}
 *
 * @throws ReflectionException
 */
function verdict(string $abstract, Application $app): array
{
    try {
        $resolved = $app->make($abstract);
    } catch (Throwable $error) { // @ignoreException
        $setting = missingSetting($error);

        return $setting === null
            ? [!isClient($abstract), 'error ' . $error::class . ': ' . $error->getMessage()]
            : [true, "missing-config {$setting}"];
    }

    $found = is_object($resolved) ? inspect($resolved) : ['hosts' => [], 'standIns' => []];
    $outside = array_filter($found['hosts'], static fn(string $host): bool => !isLocalHost($host));

    return match (true) {
        $outside !== [] => [false, 'production-url ' . implode(' ', $outside)],
        $found['standIns'] !== [] => [true, 'stand-in ' . implode(' ', $found['standIns'])],
        !isClient($abstract) => [true, 'not-a-client'],
        $found['hosts'] === [ClientNames::VENDOR_FAKE] => [true, 'vendor-fake ' . ClientNames::VENDOR_FAKE . " (production by default; needs a user's own key)"],
        default => [false, 'real client ' . get_debug_type($resolved) . ', with no missing-config error'],
    };
}

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';

if (!$app instanceof Application) {
    throw new LogicException('bootstrap/app.php did not return the application; run this from the app root');
}

$app->make(Kernel::class)->bootstrap();
$app->loadDeferredProviders();

$output = new ConsoleOutput();
$bindings = array_values(array_filter(
    array_map(strval(...), array_keys($app->getBindings())),
    static fn(string $abstract): bool => str_starts_with($abstract, 'App\\'),
));
$failures = 0;
$clients = 0;

if (!$app->isLocal()) {
    $output->writeln("FAIL APP_ENV is {$app->environment()}, not local");
    ++$failures;
}

foreach (array_diff(ClientNames::OUTSIDE_THE_PATTERN, $bindings) as $unbound) {
    $output->writeln("FAIL {$unbound} is no longer bound; update ClientNames::OUTSIDE_THE_PATTERN");
    ++$failures;
}

sort($bindings);

foreach ($bindings as $abstract) {
    [$passed, $outcome] = verdict($abstract, $app);
    $clients += isClient($abstract) ? 1 : 0;
    $failures += $passed ? 0 : 1;

    if (isClient($abstract) || !$passed) {
        $output->writeln(($passed ? 'ok' : 'FAIL') . " {$abstract} {$outcome}", OutputInterface::OUTPUT_RAW);
    }
}

$output->writeln("client-resolution: {$clients} clients in " . count($bindings) . " bindings, {$failures} failed");
exit($failures === 0 ? 0 : 1);
