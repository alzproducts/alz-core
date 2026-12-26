<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

#[CoversNothing]
final class ProductImageReplaceEndpointTest extends ProductImageEndpointTestCase
{
    #[Test]
    public function a_replacement_is_master_version_2_and_version_1_is_kept(): void
    {
        $image = $this->upload(self::jpeg())->json('data.id');
        Queue::fake();

        $response = $this->replace($image, self::otherJpeg());

        $response->assertAccepted();
        $this->assertSame([$image, 'processing'], [$response->json('data.id'), $response->json('data.status')]);
        $this->assertSame(
            [[1, self::fixture('photo-640x480.jpg')], [2, self::fixture('rotated-p3-320x240.jpg')]],
            $this->masters($image),
        );
    }

    #[Test]
    public function a_replacement_without_alt_text_keeps_the_place_and_alt_text(): void
    {
        $this->givenShopImages(9401, 9402, 9403);

        $this->replace($this->imageId(9402), self::jpeg())->assertAccepted();

        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2], $this->shop->positions());
        $this->assertSame('Alt text 9402', $this->shop->images[self::NEW]['description']);
    }

    #[Test]
    public function a_replacement_with_alt_text_changes_it_in_the_shop(): void
    {
        $this->givenShopImages(9401, 9402);

        $this->replace($this->imageId(9401), self::jpeg(), 'Folding grab rail')->assertAccepted()->assertJsonPath('data.alt_text', 'Folding grab rail');

        $this->assertSame(['description' => 'Folding grab rail', 'sortOrder' => 0], $this->shop->images[self::NEW]);
    }
}
