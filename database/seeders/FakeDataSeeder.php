<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Infrastructure\Database\DatabaseGateway;
use Database\Seeders\OrderSlice\OrderSliceSeeder;
use Database\Seeders\ProductSlice\ProductSliceSeeder;
use Illuminate\Database\Seeder;

final class FakeDataSeeder extends Seeder
{
    public function __construct(
        private readonly DatabaseGateway $database,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function run(): void
    {
        $this->database->transact(function (): void {
            $this->call([ProductSliceSeeder::class, OrderSliceSeeder::class]);
        });
    }
}
