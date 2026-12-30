<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use Error;

/**
 * An Error, because the upload catches none: a dead worker saves nothing more.
 */
final class WorkerDiedError extends Error {}
