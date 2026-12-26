<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversNothing]
final class ProductImageAccessTest extends ProductImageEndpointTestCase
{
    private const int UNKNOWN_PRODUCT_ID = 2147466009;

    #[Test]
    #[TestWith(['GET', null])]
    #[TestWith(['POST', null])]
    #[TestWith(['PUT', self::UNKNOWN_IMAGE])]
    #[TestWith(['DELETE', self::UNKNOWN_IMAGE])]
    public function a_request_without_a_login_answers_401(string $method, ?string $imageId): void
    {
        $this->json($method, self::url($imageId))->assertUnauthorized();
    }

    #[Test]
    public function an_image_of_another_product_answers_404_and_is_left_as_it_was(): void
    {
        $this->givenShopImages(9401);
        $image = $this->imageId(9401);

        $this->replace($image, self::jpeg(), productId: self::OTHER_PRODUCT_ID)->assertNotFound();
        $this->remove($image, self::OTHER_PRODUCT_ID)->assertNotFound();

        $this->assertSame([], $this->images(self::OTHER_PRODUCT_ID)->assertOk()->json('data'));
        $this->assertSame([], $this->bucket->objects);
        $this->assertSame([], $this->shop->writes);
        $this->assertSame([$image], $this->images()->json('data.*.id'));
    }

    #[Test]
    public function a_product_id_that_is_not_a_number_answers_404(): void
    {
        $this->asRole('admin')->getJson('/api/products/abc/images')->assertNotFound();
        $this->asRole('admin')->deleteJson('/api/products/abc/images/' . self::UNKNOWN_IMAGE)->assertNotFound();
    }

    #[Test]
    public function an_unknown_product_answers_404_on_every_route(): void
    {
        $this->images(self::UNKNOWN_PRODUCT_ID)->assertNotFound();
        $this->upload(self::jpeg(), productId: self::UNKNOWN_PRODUCT_ID)->assertNotFound();
        $this->replace(self::UNKNOWN_IMAGE, self::jpeg(), productId: self::UNKNOWN_PRODUCT_ID)->assertNotFound();
        $this->remove(self::UNKNOWN_IMAGE, self::UNKNOWN_PRODUCT_ID)->assertNotFound();

        $this->assertSame([], $this->bucket->objects);
    }
}
