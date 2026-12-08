<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVideo;
use App\Models\User;
use App\Services\Catalog\ProductService;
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
            'name' => $product->name, 'weight' => 100, 'price' => 10000,
            'stock' => $product->stock, 'stock_original' => $product->stock, 'is_active' => 1,
        ], $extra);
    }

    public static function youtubeLinks(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s', 'dQw4w9WgXcQ'],
            'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'dQw4w9WgXcQ'],
            'shorts' => ['https://youtube.com/shorts/abcdefghijk', 'abcdefghijk'],
            'mobile, no scheme' => ['m.youtube.com/watch?v=abc-def_123', 'abc-def_123'],
            'embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'other site' => ['https://vimeo.com/123456', null],
            'fake host' => ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ', null],
            'bare id' => ['dQw4w9WgXcQ', null],
            'channel page' => ['https://www.youtube.com/@mga', null],
        ];
    }

    #[DataProvider('youtubeLinks')]
    public function test_youtube_id_is_parsed_from_common_links(string $url, ?string $expected): void
    {
        $this->assertSame($expected, ProductVideo::youtubeId($url));
    }

    public function test_admin_adds_youtube_link_and_uploaded_video(): void
    {
        $product = Product::factory()->create(['stock' => 3]);

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'video_links' => ['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', ''],
            'videos' => [UploadedFile::fake()->create('demo.mp4', 500, 'video/mp4')],
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $videos = $product->videos;
        $this->assertSame(2, $product->video_count);
        $this->assertCount(2, $videos, 'link YouTube yang sama hanya disimpan sekali');
        $this->assertSame('dQw4w9WgXcQ', $videos[0]->youtube_id);
        $this->assertSame(ProductVideo::UPLOAD, $videos[1]->source);
        Storage::disk('public')->assertExists($videos[1]->path);
    }

    public function test_videos_can_be_reordered_and_removed(): void
    {
        $product = Product::factory()->create(['stock' => 1]);
        $a = $product->videos()->create(['source' => 'youtube', 'youtube_id' => 'aaaaaaaaaaa', 'sort_order' => 0]);
        Storage::disk('public')->put('products/videos/b.mp4', 'x');
        $b = $product->videos()->create(['source' => 'upload', 'path' => 'products/videos/b.mp4', 'sort_order' => 1]);
        $c = $product->videos()->create(['source' => 'youtube', 'youtube_id' => 'ccccccccccc', 'sort_order' => 2]);
        $product->forceFill(['video_count' => 3])->save();

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload($product, [
            'video_order' => [$c->id, $b->id, $a->id],
            'remove_videos' => [$b->id],
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([$c->id, $a->id], $product->videos->pluck('id')->all());
        $this->assertSame(2, $product->video_count);
        $this->assertModelMissing($b);
        Storage::disk('public')->assertMissing('products/videos/b.mp4');
    }

    public function test_invalid_link_wrong_format_and_limit_are_rejected(): void
    {
        $product = Product::factory()->create(['stock' => 1]);
        $this->actingAs($this->admin);

        $this->put(route('admin.products.update', $product), $this->payload($product, [
            'video_links' => ['https://vimeo.com/123'],
        ]))->assertSessionHasErrors('video_links.0');

        $this->put(route('admin.products.update', $product), $this->payload($product, [
            'videos' => [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')],
        ]))->assertSessionHasErrors('videos.0');

        config(['shop.product_videos.max' => 2]);
        $product->videos()->create(['source' => 'youtube', 'youtube_id' => 'aaaaaaaaaaa']);
        $this->put(route('admin.products.update', $product), $this->payload($product, [
            'video_links' => ['https://youtu.be/bbbbbbbbbbb', 'https://youtu.be/ccccccccccc'],
        ]))->assertSessionHasErrors('videos');

        $this->assertSame(1, $product->videos()->count());
    }

    public function test_product_page_shows_videos_after_cover_and_card_shows_badge(): void
    {
        $product = Product::factory()->create(['name' => 'Tripod Video', 'stock' => 5]);
        ProductImage::factory()->for($product)->create(['sort_order' => 0]);
        ProductImage::factory()->for($product)->create(['sort_order' => 1]);
        $product->videos()->create(['source' => 'youtube', 'youtube_id' => 'dQw4w9WgXcQ', 'sort_order' => 0]);
        $product->videos()->create(['source' => 'upload', 'path' => 'products/videos/demo.mp4', 'sort_order' => 1]);
        $product->forceFill(['video_count' => 2])->save();

        $media = $product->refresh()->load('images', 'videos')->galleryMedia();
        $this->assertSame(['image', 'video', 'video', 'image'], $media->pluck('type')->all());

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', false)
            ->assertSee('products/videos/demo.mp4#t=0.1', false)
            ->assertSee('Lihat video');

        $this->get(route('products.index'))->assertOk()->assertSee('Ada video produk');
    }

    public function test_deleting_product_deletes_video_files(): void
    {
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/videos/x.mp4', 'x');
        $product->videos()->create(['source' => 'upload', 'path' => 'products/videos/x.mp4']);

        app(ProductService::class)->delete($product);

        Storage::disk('public')->assertMissing('products/videos/x.mp4');
        $this->assertSame(0, ProductVideo::count());
    }

    public function test_admin_form_shows_video_section(): void
    {
        $product = Product::factory()->create();
        $product->videos()->create(['source' => 'youtube', 'youtube_id' => 'dQw4w9WgXcQ']);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('Video produk')
            ->assertSee('name="videos[]"', false)
            ->assertSee('dQw4w9WgXcQ');
    }
}
