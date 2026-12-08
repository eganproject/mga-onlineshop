<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVideo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductVideoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->admin()->create();
    }

    private function payload(Product $product, array $extra = []): array
    {
        return array_merge([
            'name' => $product->name, 'weight' => 100, 'price' => 1000, 'stock' => $product->stock, 'stock_original' => $product->stock,
        ], $extra);
    }

    public static function youtubeLinks(): array
    {
        return [
            'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'dQw4w9WgXcQ'],
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s', 'dQw4w9WgXcQ'],
            'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ?feature=share', 'dQw4w9WgXcQ'],
            'mobile' => ['m.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'not youtube' => ['https://vimeo.com/123456', null],
            'bad id' => ['https://youtu.be/short', null],
        ];
    }

    #[DataProvider('youtubeLinks')]
    public function test_youtube_id_is_parsed(string $url, ?string $expected): void
    {
        $this->assertSame($expected, ProductVideo::parseYoutubeId($url));
    }

    public function test_admin_adds_youtube_link_and_uploaded_video(): void
    {
        $product = Product::factory()->create(['stock' => 3]);

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'youtube_urls' => ['https://youtu.be/dQw4w9WgXcQ', ''],
            'videos' => [UploadedFile::fake()->create('demo.mp4', 2048, 'video/mp4')],
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(2, $product->video_count);
        [$youtube, $upload] = $product->videos->all();
        $this->assertTrue($youtube->isYoutube());
        $this->assertSame('dQw4w9WgXcQ', $youtube->youtube_id);
        $this->assertSame(ProductVideo::SOURCE_UPLOAD, $upload->source);
        Storage::disk('public')->assertExists($upload->path);

        // Hapus video unggahan → file ikut terhapus, ringkasan ikut turun.
        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'remove_videos' => [$upload->id],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, $product->refresh()->video_count);
        $this->assertModelMissing($upload);
        Storage::disk('public')->assertMissing($upload->path);
    }

    public function test_invalid_video_input_is_rejected(): void
    {
        $product = Product::factory()->create(['stock' => 1]);

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'youtube_urls' => ['https://example.com/video'],
            'videos' => [UploadedFile::fake()->create('iphone.mov', 100, 'video/quicktime')],
        ]))->assertSessionHasErrors(['youtube_urls.0', 'videos.0']);

        config(['shop.product_videos.max' => 2]);
        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'youtube_urls' => ['https://youtu.be/dQw4w9WgXcQ', 'https://youtu.be/aaaaaaaaaaa', 'https://youtu.be/bbbbbbbbbbb'],
        ]))->assertSessionHasErrors('youtube_urls');

        config(['shop.product_videos.max_mb' => 1]);
        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'videos' => [UploadedFile::fake()->create('besar.mp4', 3000, 'video/mp4')],
        ]))->assertSessionHasErrors('videos.0');

        $this->assertSame(0, $product->videos()->count());
    }

    public function test_video_shows_in_gallery_after_cover_and_card_gets_badge(): void
    {
        $product = Product::factory()->create(['name' => 'Tripod Banner X', 'stock' => 5]);
        ProductImage::factory()->for($product)->count(2)->sequence(['sort_order' => 0], ['sort_order' => 1])->create();
        $product->videos()->create(['source' => 'youtube', 'youtube_id' => 'dQw4w9WgXcQ']);
        $product->videos()->create(['source' => 'upload', 'path' => 'products/videos/demo.mp4']);
        $product->forceFill(['video_count' => 2])->save();

        $items = $product->load('images', 'videos')->galleryItems();
        $this->assertSame(['image', 'youtube', 'video', 'image'], array_column($items, 'type'));

        $this->get(route('products.show', $product))->assertOk()
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', false)
            ->assertSee('products/videos/demo.mp4#t=0.1', false);

        $this->get(route('products.index'))->assertOk()->assertSee('Ada video produk');
    }

    public function test_deleting_product_removes_video_files(): void
    {
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/videos/a.mp4', 'x');
        $product->videos()->create(['source' => 'upload', 'path' => 'products/videos/a.mp4']);

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $product))->assertRedirect();

        Storage::disk('public')->assertMissing('products/videos/a.mp4');
    }

    public function test_admin_form_shows_video_section(): void
    {
        $this->actingAs($this->admin)->get(route('admin.products.create'))->assertOk()
            ->assertSee('Video produk')->assertSee('Tempel link YouTube');
    }
}
