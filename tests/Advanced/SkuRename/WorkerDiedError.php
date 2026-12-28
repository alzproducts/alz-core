<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use Error;

/**
 * An Error, because the rename catches none: a dead worker stores nothing and tells nobody.
 */
final class WorkerDiedError extends Error {}
