<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use Error;

/**
 * A killed worker process. The code under test may catch it, but every later call of the same run throws it again.
 */
final class WorkerDiedError extends Error {}
