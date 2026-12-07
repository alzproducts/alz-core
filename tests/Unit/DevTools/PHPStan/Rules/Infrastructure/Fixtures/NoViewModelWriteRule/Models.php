<?php

declare(strict_types=1);

namespace App\Infrastructure\RuleFixture\Models;

use Illuminate\Database\Eloquent\Model;

final class ProductViewModel extends Model {}

final class ProductModel extends Model {}

final readonly class Writer
{
    public function write(ProductViewModel $view, ProductModel $product): mixed
    {
        $product->save();
        $view->save(); // error
        ProductViewModel::query()->update(['name' => 'Renamed']); // error
        ProductViewModel::create(['name' => 'New']); // error

        return $view->getAttribute('name');
    }
}
