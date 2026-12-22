<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

enum SuiteStatus: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Errored = 'errored';
    case NotFinished = 'not-finished';
}
