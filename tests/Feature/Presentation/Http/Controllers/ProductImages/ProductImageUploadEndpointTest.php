<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Jcupitt\Vips\Image;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversNothing]
final class ProductImageUploadEndpointTest extends ProductImageEndpointTestCase
{
    private const int MAX_FILE_BYTES = 20_000_000;

    private const string GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";

    #[Test]
    public function a_jpeg_is_accepted_as_processing_and_its_master_is_stored(): void
    {
        Queue::fake();

        $response = $this->upload(self::jpeg(), 'Grab rail');

        $response->assertAccepted();
        $image = $response->json('data');
        $this->assertSame([[1, self::fixture('photo-640x480.jpg')]], $this->masters($image['id']));
        unset($image['id']);
        $this->assertSame([
            'position' => null,
            'url' => null,
            'alt_text' => 'Grab rail',
            'quality_tier' => 'poor',
            'master_width' => 640,
            'master_height' => 480,
            'master_source' => 'uploaded',
            'status' => 'processing',
            'failure_reason' => null,
        ], $image);
    }

    #[Test]
    public function the_queued_jobs_add_the_image_and_its_alt_text_to_the_shop(): void
    {
        $this->givenShopImages(9401);

        $id = $this->upload(self::jpeg(), 'Grab rail')->assertAccepted()->json('data.id');

        $this->assertSame($id, $this->imageId(self::NEW));
        $this->assertSame(['description' => 'Grab rail', 'sortOrder' => 1], $this->shop->images[self::NEW]);
    }

    /** @param non-empty-string $contents */
    #[Test]
    #[DataProvider('refusedFiles')]
    public function a_refused_file_answers_422_and_stores_nothing(string $name, string $contents): void
    {
        $this->upload(UploadedFile::fake()->createWithContent($name, $contents))->assertUnprocessable();

        $this->assertSame([], $this->bucket->objects);
        $this->assertSame(0, DB::table('catalog.product_images')->where('product_external_id', self::PRODUCT_ID)->count());
        $this->assertSame([], $this->shop->writes);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedFiles(): iterable
    {
        $jpeg = (string) \file_get_contents(\dirname(__DIR__, 5) . '/Fixtures/Images/photo-640x480.jpg');

        yield '20,000,001 bytes' => ['big.jpg', \mb_str_pad($jpeg, self::MAX_FILE_BYTES + 1, "\0", encoding: '8bit')];
        yield 'a GIF' => ['photo.gif', self::GIF];
    }

    #[Test]
    public function a_small_file_with_over_100_megapixels_is_refused(): void
    {
        $png = Image::black(20_000, 5_001)->pngsave_buffer(['bitdepth' => 1]);
        $this->assertLessThan(100_000, \mb_strlen($png, '8bit'));

        $this->upload(UploadedFile::fake()->createWithContent('huge.png', $png))
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'The image is over 100 megapixels.');

        $this->assertSame([], $this->bucket->objects);
    }

    #[Test]
    public function a_request_without_a_file_answers_422(): void
    {
        $this->asRole('admin')->postJson(self::url(), ['image' => 'photo.jpg'])->assertUnprocessable();
    }
}
