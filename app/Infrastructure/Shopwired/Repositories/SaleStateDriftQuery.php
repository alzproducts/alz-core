<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Infrastructure\Catalog\Product\Models\ProductViewModel;
use App\Infrastructure\Shopwired\Models\ProductSaleSettingsModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Products whose sale category, sale fields or settings row disagree with their sale price.
 */
final class SaleStateDriftQuery
{
    /** A settings row this new on a product not on sale can be a sale that is starting: the row is saved before the price is sent. */
    private const int STARTING_SALE_HOURS = 24;

    // intentional: the local custom_fields lag ShopWired writes, so a caller refreshes the product and asks again before it corrects anything.
    /** @return Builder<ProductViewModel> */
    public static function forSaleCategory(int $saleCategoryId): Builder
    {
        return ProductViewModel::query()
            ->select('external_id')
            ->where(static function (Builder $drifted) use ($saleCategoryId): void {
                $drifted
                    ->where(static fn(Builder $onSale): Builder => self::whereOnSaleIncomplete($onSale, $saleCategoryId))
                    ->orWhere(static fn(Builder $offSale): Builder => self::whereSaleLeftBehind($offSale, $saleCategoryId));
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
                ->orWhereNotIn('external_id', self::productIdsWithSettings()));
    }

    /**
     * @param Builder<ProductViewModel> $query
     *
     * @return Builder<ProductViewModel>
     */
    private static function whereSaleLeftBehind(Builder $query, int $saleCategoryId): Builder
    {
        $startingSaleCutoff = CarbonImmutable::now()->subHours(self::STARTING_SALE_HOURS);

        return $query->where('has_any_sale', false)
            ->where(static fn(Builder $leftover): Builder => $leftover
                ->whereJsonContains('category_ids', $saleCategoryId)
                ->orWhereIn('external_id', self::productIdsWithSettings()->where('updated_at', '<=', $startingSaleCutoff))
                ->orWhere(static fn(Builder $fields): Builder => $fields
                    ->where(self::whereAnySaleFieldFilled(...))
                    ->whereNotIn('external_id', self::productIdsWithSettings()->where('updated_at', '>', $startingSaleCutoff))));
    }

    /** @param Builder<ProductViewModel> $query */
    private static function whereAnySaleFieldFilled(Builder $query): void
    {
        foreach (SaleCustomField::cases() as $field) {
            $query->orWhere("custom_fields->{$field->value}", '<>', '');
        }
    }

    /** @return Builder<ProductSaleSettingsModel> */
    private static function productIdsWithSettings(): Builder
    {
        return ProductSaleSettingsModel::query()->select('product_external_id');
    }
}
