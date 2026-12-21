<?php

declare(strict_types=1);

namespace Tests\Unit\Database\ProductSlice;

use Database\Seeders\ProductSlice\ProfileSliceGenerator;
use Database\Seeders\ProductSlice\SeedIds;
use Database\Seeders\ProductSlice\SeedProfile;
use Database\Seeders\ProductSlice\SliceRows;

final class SliceFixture
{
    public const int SEED = 20_261_030;

    public const int SALE_CATEGORY_ID = SeedIds::SALE_CATEGORY_ID;

    /** @var array<string, SliceRows> */
    private static array $cache = [];

    public static function profile(): SeedProfile
    {
        return SeedProfile::fromFile();
    }

    public static function rows(int $seed = self::SEED, int $saleCategoryId = self::SALE_CATEGORY_ID): SliceRows
    {
        return self::$cache[$seed . ':' . $saleCategoryId] ??= self::generate($seed, $saleCategoryId);
    }

    /**
     * Drops the cached slices and hands their memory back, so a Pest worker does not carry about 50M per slice
     * into every later test file it runs. Slice test classes call it after their last test (ReleasesSliceFixture).
     */
    public static function forget(): void
    {
        self::$cache = [];
        \gc_collect_cycles();
        \gc_mem_caches();
    }

    public static function generate(int $seed = self::SEED, int $saleCategoryId = self::SALE_CATEGORY_ID): SliceRows
    {
        return new ProfileSliceGenerator()->generate(self::profile(), $seed, $saleCategoryId);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<mixed>
     */
    public static function column(array $rows, string $column): array
    {
        return \array_map(static fn(array $row): mixed => $row[$column] ?? null, $rows);
    }
}
