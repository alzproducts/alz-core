<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\NoBorrowedModelConnectionRule;

use App\Infrastructure\Catalog\Product\Models\ProductModel;
use App\Infrastructure\Database\DatabaseGateway;
use Illuminate\Database\Query\Builder;

final class Connections
{
    public function borrowed(ProductModel $model): array
    {
        return [
            ProductModel::query()->getConnection()->select('SELECT 1'),
            $model->getConnection()->select('SELECT 1'),
            ProductModel::query()->where('id', 1)->getConnection(),
        ];
    }

    public function allowed(DatabaseGateway $gateway, Builder $scope): array
    {
        return [
            $gateway->connection()->select('SELECT 1'),
            $scope->getConnection()->select('SELECT 1'),
            $gateway->connection()->table('catalog.products')->getConnection(),
        ];
    }
}
