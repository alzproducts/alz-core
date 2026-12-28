<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use Error;

/**
 * An Error, because the use case catches none: a dead worker returns nothing to the queue.
 */
final class WorkerDiedError extends Error {}
