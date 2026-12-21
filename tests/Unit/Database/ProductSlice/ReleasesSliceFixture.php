<?php

declare(strict_types=1);

namespace Tests\Unit\Database\ProductSlice;

use Override;

/** For test classes that read SliceFixture: forgets its cached slices once the class's last test has run. */
trait ReleasesSliceFixture
{
    #[Override]
    public static function tearDownAfterClass(): void
    {
        SliceFixture::forget();
        parent::tearDownAfterClass();
    }
}
