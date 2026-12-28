<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Infrastructure\Catalog\Product\Models\ProductViewModel;
use App\Infrastructure\Shopwired\Models\ProductSaleSettingsModel;
use Illuminate\Database\Eloquent\Builder;

final class SaleStateDriftQuery
{
    // intentional: the local custom_fields lag ShopWired writes, so a caller refreshes the product and asks again before it corrects anything.
    /** @return Builder<ProductViewModel> */
    public static function forSaleCategory(int $saleCategoryId): Builder
    {
        return ProductViewModel::query()
            ->select('external_id')
            ->where(static function (Builder $drifted) use ($saleCategoryId): void {
                $drifted
                    ->where(static fn(Builder $onSale): Builder => self::whereOnSaleIncomplete($onSale, $saleCategoryId))
                    ->orWhere(/** @param Builder<ProductViewModel> $offSale */ static fn(Builder $offSale): Builder => self::whereSaleLeftBehind($offSale, $saleCategoryId));
            });
    }

    /**
     * @param Builder<ProductViewModel> $query
     *
     * @return Builder<ProductViewModel>
     */
    private static function whereOnSaleIncomplete(Builder $query, int $saleCategoryId): Builder
    {
        return $query->where('has_any_sale', true)
            ->where(static fn(Builder $missing): Builder => $missing
                ->whereJsonDoesntContain('category_ids', $saleCategoryId)
                ->orWhereNotIn('external_id', self::productIdsWithSettings())
                ->orWhere(self::whereEverySaleFieldBlank(...)));
    }

    /**
     * @param Builder<ProductViewModel> $query
     *
     * @return Builder<ProductViewModel>
     */
    private static function whereSaleLeftBehind(Builder $query, int $saleCategoryId): Builder
    {
        return $query->where('has_any_sale', false)
            ->where(static fn(Builder $leftover): Builder => $leftover
                ->whereJsonContains('category_ids', $saleCategoryId)
                ->orWhereIn('external_id', self::productIdsWithSettings()->where('updated_at', '<=', ProductSaleSettingsModel::startingSaleCutoff()))
                ->orWhere(self::whereAnySaleFieldFilled(...)));
    }

    /** @param Builder<ProductViewModel> $query */
    private static function whereAnySaleFieldFilled(Builder $query): void
    {
        foreach (SaleCustomField::cases() as $field) {
            $query->orWhere("custom_fields->{$field->value}", '<>', '');
        }
    }

    /** @param Builder<ProductViewModel> $query */
    private static function whereEverySaleFieldBlank(Builder $query): void
    {
        foreach (SaleCustomField::cases() as $field) {
            $query->where(static fn(Builder $blank): Builder => $blank
                ->whereNull("custom_fields->{$field->value}")
                ->orWhere("custom_fields->{$field->value}", ''));
        }
    }

    /** @return Builder<ProductSaleSettingsModel> */
    private static function productIdsWithSettings(): Builder
    {
        return ProductSaleSettingsModel::query()->select('product_external_id');
    }
}
