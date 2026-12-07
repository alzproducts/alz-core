<?php

declare(strict_types=1);

namespace App\Presentation\Http\RuleFixture;

use Psr\Log\LoggerInterface;

final readonly class ReadonlyMiddleware
{
    public function __construct(private LoggerInterface $logger) {}
}

final class PromotableMiddleware // error
{
    public function __construct(private readonly LoggerInterface $logger) {}
}

final class StatelessMiddleware // error
{
    public function handle(): void {}
}

final class StatefulMiddleware
{
    private int $seen = 0;
}

final class StatelessHelper
{
    public function handle(): void {}
}
