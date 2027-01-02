<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use Error;

/**
 * A killed worker process. The code under test may catch it, but every later call of the same worker throws it again.
 */
final class WorkerDiedError extends Error {}
