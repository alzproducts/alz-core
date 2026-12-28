<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\ListDefaultSupplierNamesUseCase;
use App\Application\Contracts\Catalog\VariationQueryRepositoryInterface;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ListDefaultSupplierNamesUseCase::class)]
final class ListDefaultSupplierNamesUseCaseTest extends TestCase
{
    #[Test]
    public function returns_the_repository_names_and_logs_how_many(): void
    {
        $repository = Mockery::mock(VariationQueryRepositoryInterface::class);
        $repository->shouldReceive('defaultSupplierNames')->once()->andReturn(['Acme', 'Zebra']);
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('info')->once()->with('Listing default supplier names');
        $logger->shouldReceive('info')->once()->with('Listed default supplier names', ['returned' => 2]);

        $names = (new ListDefaultSupplierNamesUseCase($repository, $logger))->execute();

        self::assertSame(['Acme', 'Zebra'], $names);
    }
}
