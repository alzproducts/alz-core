<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use RuntimeException;

/**
 * Stands in for the queue's own error when the alert's listener cannot be queued, which no contract declares.
 */
final class AlertNotQueuedException extends RuntimeException {}
