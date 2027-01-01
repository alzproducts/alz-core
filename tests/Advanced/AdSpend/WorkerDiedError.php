<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use Error;

/**
 * An Error, because the sync catches none: a dead worker saves nothing more.
 */
final class WorkerDiedError extends Error {}
